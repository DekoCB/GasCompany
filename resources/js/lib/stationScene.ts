import * as THREE from 'three';
import { EffectComposer } from 'three/examples/jsm/postprocessing/EffectComposer.js';
import { OutputPass } from 'three/examples/jsm/postprocessing/OutputPass.js';
import { RenderPass } from 'three/examples/jsm/postprocessing/RenderPass.js';
import { UnrealBloomPass } from 'three/examples/jsm/postprocessing/UnrealBloomPass.js';
import { Reflector } from 'three/examples/jsm/objects/Reflector.js';

/*
 * Estación de servicio "Andina Gas" modelada en 3D (todo procedural, sin archivos externos):
 * marquesina con franja luminosa, islas con surtidores, tienda de cristal, cartel de precios,
 * tanque y jaula de balones de GLP, camioneta, postes de luz, cordillera, cielo y estrellas.
 * La hora del día (k: 0 mañana, 1 noche) cambia luces, cielo, niebla y emisivos.
 */

const lerp = (a: number, b: number, t: number) => a + (b - a) * t;

function seeded(seed: number) {
    let s = seed;
    return () => {
        s = (s * 16807) % 2147483647;
        return (s - 1) / 2147483646;
    };
}

function canvasTexture(w: number, h: number, draw: (g: CanvasRenderingContext2D) => void, srgb = true) {
    const c = document.createElement('canvas');
    c.width = w;
    c.height = h;
    draw(c.getContext('2d')!);
    const t = new THREE.CanvasTexture(c);
    t.anisotropy = 8;
    if (srgb) t.colorSpace = THREE.SRGBColorSpace;
    return t;
}

const FONT = '"Instrument Sans", system-ui, sans-serif';

export class StationScene {
    /** 0 = vista frontal (inicio), 1 = vista en tres cuartos (formulario). */
    cam = 0;
    /** 0 = mañana, 1 = noche. */
    k = 0;
    /** Entrada: 0 = zoom cercano, 1 = encuadre final. */
    intro = 1;
    /** Estado de cada letra de la palabra gigante (opacidad y caída en metros). */
    letters: { o: number; y: number }[] = [];
    pointer = { x: 0, y: 0 };
    /** Pilas de balones de primer plano: 0 = en su sitio, 1 = fuera de cuadro. */
    moundL = 0;
    moundR = 0;
    private moundGroupL?: THREE.Group;
    private moundGroupR?: THREE.Group;

    private renderer: THREE.WebGLRenderer;
    private composer: EffectComposer;
    private bloom: UnrealBloomPass;
    scene = new THREE.Scene();
    camera = new THREE.PerspectiveCamera(38, 16 / 9, 0.5, 900);
    private glow: { mat: THREE.MeshStandardMaterial; day: number; night: number; dayColor?: THREE.Color; nightColor?: THREE.Color }[] = [];
    private nightLights: { light: THREE.PointLight; night: number }[] = [];
    private sun = new THREE.DirectionalLight(0xffffff, 1);
    private hemi = new THREE.HemisphereLight(0xffffff, 0x445066, 1);
    private skyMat!: THREE.ShaderMaterial;
    private stars!: THREE.Points;
    private sunSprite!: THREE.Sprite;
    private moonSprite!: THREE.Sprite;
    private clouds: THREE.Sprite[] = [];
    private mountainMats: THREE.MeshStandardMaterial[] = [];
    private snowMats: THREE.MeshStandardMaterial[] = [];
    private treeMat!: THREE.MeshStandardMaterial;
    private asphalt!: THREE.MeshStandardMaterial;
    private wordMats: THREE.MeshBasicMaterial[] = [];
    private wordMeshes: THREE.Mesh[] = [];
    private raf = 0;
    private running = true;
    private w = 1;
    private h = 1;
    private visibleHandler = () => {
        this.running = !document.hidden;
    };
    private tmpA = new THREE.Color();
    private tmpB = new THREE.Color();

    constructor(private canvas: HTMLCanvasElement) {
        this.renderer = new THREE.WebGLRenderer({ canvas, antialias: true, powerPreference: 'high-performance' });
        this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.5));
        this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
        this.renderer.shadowMap.enabled = true;
        this.renderer.shadowMap.type = THREE.PCFShadowMap;

        this.scene.fog = new THREE.FogExp2(0xcfe0ee, 0.0045);
        this.buildSky();
        this.buildLights();
        this.buildGround();
        this.buildCanopy();
        this.buildStore();
        this.buildPylon();
        this.buildGasStorage();
        this.buildCar();
        this.buildLightPoles();
        this.buildScenery();
        this.buildForeground();
        this.buildWord();

        this.composer = new EffectComposer(this.renderer);
        this.composer.addPass(new RenderPass(this.scene, this.camera));
        this.bloom = new UnrealBloomPass(new THREE.Vector2(512, 512), 0.3, 0.5, 1.0);
        this.composer.addPass(this.bloom);
        this.composer.addPass(new OutputPass());

        document.addEventListener('visibilitychange', this.visibleHandler);
        this.resize();
        this.loop = this.loop.bind(this);
        this.raf = requestAnimationFrame(this.loop);
    }

    // ---------------------------------------------------------------- utilidades
    private std(color: number | string, rough = 0.7, metal = 0) {
        return new THREE.MeshStandardMaterial({ color, roughness: rough, metalness: metal });
    }

    private glowMat(color: number | string, day: number, night: number, map?: THREE.Texture, nightColor?: number) {
        const mat = new THREE.MeshStandardMaterial({
            color: map ? 0xffffff : color,
            emissive: map ? 0xffffff : new THREE.Color(color),
            emissiveIntensity: day,
            roughness: 0.5,
        });
        if (map) {
            mat.map = map;
            mat.emissiveMap = map;
        }
        this.glow.push({ mat, day, night, dayColor: nightColor !== undefined ? new THREE.Color(color) : undefined, nightColor: nightColor !== undefined ? new THREE.Color(nightColor) : undefined });
        return mat;
    }

    private box(w: number, h: number, d: number, mat: THREE.Material | THREE.Material[], x = 0, y = 0, z = 0, parent: THREE.Object3D = this.scene, shadow = true) {
        const m = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), mat);
        m.position.set(x, y, z);
        m.castShadow = shadow;
        m.receiveShadow = true;
        parent.add(m);
        return m;
    }

    private addNightLight(x: number, y: number, z: number, color: number, intensity: number, distance: number) {
        const l = new THREE.PointLight(color, 0, distance, 2);
        l.position.set(x, y, z);
        this.scene.add(l);
        this.nightLights.push({ light: l, night: intensity });
    }

    // ---------------------------------------------------------------- cielo y luces
    private buildSky() {
        this.skyMat = new THREE.ShaderMaterial({
            side: THREE.BackSide,
            depthWrite: false,
            fog: false,
            uniforms: {
                top: { value: new THREE.Color() },
                mid: { value: new THREE.Color() },
                hor: { value: new THREE.Color() },
            },
            vertexShader: 'varying vec3 vP; void main(){ vP = position; gl_Position = projectionMatrix * modelViewMatrix * vec4(position,1.); }',
            fragmentShader: `varying vec3 vP; uniform vec3 top; uniform vec3 mid; uniform vec3 hor;
        void main(){ float h = normalize(vP).y; vec3 c = mix(hor, mid, smoothstep(0., .22, h)); c = mix(c, top, smoothstep(.18, .75, h)); gl_FragColor = vec4(c, 1.); }`,
        });
        this.scene.add(new THREE.Mesh(new THREE.SphereGeometry(420, 32, 16), this.skyMat));

        const r = seeded(7);
        const pos: number[] = [];
        for (let i = 0; i < 700; i++) {
            const a = r() * Math.PI * 2;
            const e = 0.08 + r() * 1.2;
            const rad = 400;
            pos.push(Math.cos(a) * Math.cos(e) * rad, Math.sin(e) * rad, Math.sin(a) * Math.cos(e) * rad);
        }
        const g = new THREE.BufferGeometry();
        g.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3));
        this.stars = new THREE.Points(g, new THREE.PointsMaterial({ color: 0xffffff, size: 1.8, sizeAttenuation: false, transparent: true, depthWrite: false, fog: false }));
        this.scene.add(this.stars);

        const glowTex = (inner: string) =>
            canvasTexture(256, 256, (c) => {
                const gr = c.createRadialGradient(128, 128, 0, 128, 128, 128);
                gr.addColorStop(0, inner);
                gr.addColorStop(0.16, inner);
                gr.addColorStop(0.2, 'rgba(255,255,255,.35)');
                gr.addColorStop(1, 'rgba(255,255,255,0)');
                c.fillStyle = gr;
                c.fillRect(0, 0, 256, 256);
            });
        this.sunSprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: glowTex('#fff6dc'), depthWrite: false, fog: false, color: 0xffe2a8 }));
        this.sunSprite.position.set(-120, 70, -330);
        this.sunSprite.scale.set(110, 110, 1);
        this.moonSprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: glowTex('#f4f7ff'), depthWrite: false, fog: false, color: 0xbfd0ff }));
        this.moonSprite.position.set(150, 95, -340);
        this.moonSprite.scale.set(70, 70, 1);
        this.scene.add(this.sunSprite, this.moonSprite);

        const cloudTex = canvasTexture(256, 128, (c) => {
            for (let i = 0; i < 16; i++) {
                const x = 40 + Math.random() * 176;
                const y = 44 + Math.random() * 40;
                const rad = 22 + Math.random() * 30;
                const gr = c.createRadialGradient(x, y, 0, x, y, rad);
                gr.addColorStop(0, 'rgba(255,255,255,.55)');
                gr.addColorStop(1, 'rgba(255,255,255,0)');
                c.fillStyle = gr;
                c.fillRect(0, 0, 256, 128);
            }
        });
        const cr = seeded(21);
        for (let i = 0; i < 12; i++) {
            const s = new THREE.Sprite(new THREE.SpriteMaterial({ map: cloudTex, transparent: true, depthWrite: false, fog: false }));
            const a = (cr() - 0.5) * 2.2;
            s.position.set(Math.sin(a) * 320, 70 + cr() * 90, -Math.cos(a) * 320);
            const sc = 120 + cr() * 140;
            s.scale.set(sc, sc * 0.5, 1);
            this.scene.add(s);
            this.clouds.push(s);
        }
    }

    private buildLights() {
        this.scene.add(this.hemi);
        this.sun.position.set(-40, 60, 50);
        this.sun.castShadow = true;
        this.sun.shadow.mapSize.set(2048, 2048);
        const sc = this.sun.shadow.camera;
        sc.left = -40;
        sc.right = 40;
        sc.top = 40;
        sc.bottom = -40;
        sc.near = 10;
        sc.far = 200;
        this.sun.shadow.bias = -0.0004;
        this.sun.shadow.normalBias = 0.05;
        this.scene.add(this.sun);
    }

    // ---------------------------------------------------------------- suelo
    private buildGround() {
        const mir = new Reflector(new THREE.PlaneGeometry(400, 400), {
            textureWidth: 768,
            textureHeight: 768,
            color: 0x777f8f,
            clipBias: 0.003,
        });
        mir.rotation.x = -Math.PI / 2;
        mir.position.y = -0.03;
        this.scene.add(mir);

        const bump = canvasTexture(
            256,
            256,
            (c) => {
                c.fillStyle = '#808080';
                c.fillRect(0, 0, 256, 256);
                for (let i = 0; i < 9000; i++) {
                    const v = 100 + Math.random() * 70;
                    c.fillStyle = `rgb(${v},${v},${v})`;
                    c.fillRect(Math.random() * 256, Math.random() * 256, 1.5, 1.5);
                }
            },
            false,
        );
        bump.wrapS = bump.wrapT = THREE.RepeatWrapping;
        bump.repeat.set(40, 40);
        this.asphalt = new THREE.MeshStandardMaterial({ color: 0x2b303b, roughness: 0.5, metalness: 0.1, transparent: true, opacity: 0.86, roughnessMap: bump, bumpMap: bump, bumpScale: 0.6 });
        const ground = new THREE.Mesh(new THREE.PlaneGeometry(400, 400), this.asphalt);
        ground.rotation.x = -Math.PI / 2;
        ground.receiveShadow = true;
        this.scene.add(ground);

        // marcas viales
        const line = this.std(0xf2efe6, 0.8);
        const yellow = this.std(0xe9b92f, 0.7);
        for (let i = -7; i <= 7; i++) this.box(0.2, 0.02, 3.2, line, i * 4.4, 0.03, 11.5, this.scene, false);
        this.box(60, 0.02, 0.22, yellow, 0, 0.03, 9.2, this.scene, false);
        for (let i = 0; i < 9; i++) this.box(0.7, 0.02, 4.6, line, -6 + i * 1.5, 0.03, 20, this.scene, false);

        // islas y bordillos
        const curb = this.std(0xd8dae0, 0.7);
        const edge = this.std(0xe9b92f, 0.6);
        for (const x of [-6, 6]) {
            this.box(10.4, 0.28, 2.6, curb, x, 0.14, 0, this.scene);
            this.box(10.4, 0.04, 0.12, edge, x, 0.3, 1.2, this.scene, false);
            this.box(10.4, 0.04, 0.12, edge, x, 0.3, -1.2, this.scene, false);
            for (const dx of [-5, 5]) {
                const b = new THREE.Mesh(new THREE.CylinderGeometry(0.22, 0.22, 1.0, 16), this.std(0xff7a1a, 0.5));
                b.position.set(x + dx, 0.78, 1.0);
                b.castShadow = true;
                this.scene.add(b);
            }
        }
        // acera frente a la tienda
        this.box(38, 0.2, 3.2, this.std(0xb9bcc6, 0.8), 0, 0.1, -9.4);
    }

    // ---------------------------------------------------------------- marquesina y surtidores
    private buildCanopy() {
        const bandTex = canvasTexture(2048, 160, (c) => {
            c.fillStyle = '#1c5fd6';
            c.fillRect(0, 0, 2048, 160);
            c.fillStyle = '#ff7a1a';
            c.fillRect(0, 128, 2048, 14);
            c.fillStyle = '#fff';
            c.font = `700 84px ${FONT}`;
            c.textAlign = 'center';
            c.textBaseline = 'middle';
            c.save();
            c.translate(1024, 62);
            (c as unknown as { letterSpacing: string }).letterSpacing = '14px';
            c.fillText('ANDINA GAS', 0, 0);
            c.restore();
        });
        const blue = this.glowMat(0x1c5fd6, 0.12, 1.0);
        const band = this.glowMat(0xffffff, 0.14, 1.15, bandTex);
        const soffit = this.glowMat(0xeef2fa, 0.45, 0.9);
        const white = this.std(0xf4f6fa, 0.45);
        const fascia = this.box(28.4, 1.4, 13.4, [blue, blue, white, soffit, band, band], 0, 6.1, 0);
        fascia.castShadow = true;
        for (const z of [-6.75, 6.75]) this.box(28.6, 0.16, 0.16, this.glowMat(0xff7a1a, 0.2, 1.2), 0, 5.4, z, this.scene, false);

        const pil = this.std(0xcfd3dc, 0.5, 0.2);
        const base = this.std(0xff7a1a, 0.5);
        for (const x of [-12.4, 0, 12.4]) {
            this.box(0.8, 5.4, 0.8, pil, x, 2.7, 0);
            this.box(0.9, 0.8, 0.9, base, x, 1.5, 0, this.scene, false);
        }

        // luces bajo la marquesina
        for (const x of [-9, -3, 3, 9]) this.addNightLight(x, 5.0, 0, 0xfff0cf, 16, 14);

        // surtidores
        for (const x of [-9.5, -6, -2.5, 2.5, 6, 9.5]) this.buildPump(x);
    }

    private buildPump(x: number) {
        const g = new THREE.Group();
        g.position.set(x, 0.28, 0);
        const body = this.std(0x1c5fd6, 0.35, 0.25);
        const head = this.std(0xff7a1a, 0.4, 0.1);
        const dark = this.std(0x161a24, 0.6);
        this.box(0.95, 1.6, 0.55, body, 0, 0.8, 0, g);
        this.box(1.05, 0.4, 0.65, head, 0, 1.75, 0, g);
        const screen = this.glowMat(0xcfeaff, 0.25, 1.0, undefined, 0xbfe3ff);
        for (const s of [1, -1]) {
            const sc = new THREE.Mesh(new THREE.PlaneGeometry(0.62, 0.4), screen);
            sc.position.set(0, 1.25, 0.285 * s);
            sc.rotation.y = s === 1 ? 0 : Math.PI;
            g.add(sc);
            this.box(0.28, 0.5, 0.12, dark, 0.28, 0.55, 0.3 * s, g, false);
            const hose = new THREE.Mesh(
                new THREE.TubeGeometry(new THREE.CatmullRomCurve3([new THREE.Vector3(0.5, 1.0, 0.3 * s), new THREE.Vector3(0.78, 0.7, 0.45 * s), new THREE.Vector3(0.6, 0.05, 0.6 * s)]), 12, 0.035, 6),
                dark,
            );
            g.add(hose);
        }
        this.scene.add(g);
    }

    // ---------------------------------------------------------------- tienda
    private buildStore() {
        const wall = this.std(0xe9e4d8, 0.8);
        const roof = this.std(0x2b3040, 0.7);
        this.box(38, 4.6, 8, wall, 0, 2.3, -15);
        this.box(39.4, 0.5, 9.4, roof, 0, 4.85, -14.6);
        this.box(39.4, 0.16, 0.2, this.glowMat(0xff7a1a, 0.15, 1.4), 0, 4.55, -9.9, this.scene, false);

        const win = this.glowMat(0xaed6f2, 0.12, 1.1, undefined, 0xffc46b);
        const pane = new THREE.Mesh(new THREE.PlaneGeometry(33, 2.9), win);
        pane.position.set(0, 2.1, -10.97);
        this.scene.add(pane);
        const mull = this.std(0x1c5fd6, 0.4, 0.3);
        for (let i = -8; i <= 8; i++) this.box(0.14, 3.0, 0.2, mull, i * 2.0, 2.1, -10.9, this.scene, false);
        this.box(33.2, 0.16, 0.22, mull, 0, 3.6, -10.9, this.scene, false);
        this.box(33.2, 0.16, 0.22, mull, 0, 0.6, -10.9, this.scene, false);

        // estantes (siluetas con luz cálida)
        const shelf = this.std(0xf1d9b0, 0.7);
        for (let i = -7; i <= 7; i += 2) this.box(1.6, 1.5, 0.5, shelf, i * 2.1, 1.1, -13.5, this.scene, false);

        const signTex = canvasTexture(1024, 128, (c) => {
            c.clearRect(0, 0, 1024, 128);
            c.fillStyle = '#10213f';
            c.fillRect(0, 0, 1024, 128);
            c.fillStyle = '#ffd58a';
            c.font = `700 70px ${FONT}`;
            c.textAlign = 'center';
            c.textBaseline = 'middle';
            (c as unknown as { letterSpacing: string }).letterSpacing = '10px';
            c.fillText('TIENDA · 24 HORAS', 512, 66);
        });
        const sign = new THREE.Mesh(new THREE.PlaneGeometry(10, 1.25), this.glowMat(0xffffff, 0.35, 1.2, signTex));
        sign.position.set(-9, 4.0, -10.88);
        this.scene.add(sign);

        this.addNightLight(-9, 2.8, -11.6, 0xffc673, 12, 20);
        this.addNightLight(9, 2.8, -11.6, 0xffc673, 12, 20);
    }

    // ---------------------------------------------------------------- cartel de precios
    private buildPylon() {
        const tex = canvasTexture(320, 780, (c) => {
            c.fillStyle = '#ffffff';
            c.fillRect(0, 0, 320, 780);
            c.fillStyle = '#1c5fd6';
            c.fillRect(0, 0, 320, 190);
            c.fillStyle = '#ff7a1a';
            c.beginPath();
            c.arc(160, 82, 54, 0, Math.PI * 2);
            c.fill();
            c.fillStyle = '#fff';
            c.beginPath();
            c.moveTo(160, 42);
            c.bezierCurveTo(196, 78, 198, 100, 160, 124);
            c.bezierCurveTo(130, 108, 132, 86, 148, 78);
            c.bezierCurveTo(150, 92, 158, 88, 160, 80);
            c.closePath();
            c.fill();
            c.fillStyle = '#fff';
            c.font = `700 26px ${FONT}`;
            c.textAlign = 'center';
            c.fillText('ANDINA GAS', 160, 172);
            const rows = [['GLP', '4.60'], ['DIESEL', '7.85'], ['G-90', '6.90'], ['G-95', '7.60']];
            rows.forEach((r, i) => {
                const y = 210 + i * 140;
                c.fillStyle = '#0b1328';
                c.fillRect(14, y, 292, 124);
                c.fillStyle = '#fff';
                c.font = `600 30px ${FONT}`;
                c.textAlign = 'left';
                c.fillText(r[0], 30, y + 44);
                c.fillStyle = '#ffc95a';
                c.font = `700 78px ${FONT}`;
                c.textAlign = 'right';
                c.fillText(r[1], 292, y + 104);
            });
        });
        const front = this.glowMat(0xffffff, 0.1, 1.0, tex);
        const side = this.std(0x1c5fd6, 0.4);
        const sign = this.box(2.6, 6.3, 0.7, [side, side, side, side, front, front], 19.5, 7.5, 8.5);
        sign.castShadow = true;
        this.box(0.5, 4.4, 0.5, this.std(0xcfd3dc, 0.4, 0.3), 19.5, 2.2, 8.5);
        this.addNightLight(19.5, 7.5, 11, 0xffd9a0, 18, 20);
    }

    // ---------------------------------------------------------------- GLP
    private buildGasStorage() {
        const white = this.std(0xf0f2f6, 0.3, 0.2);
        const tank = new THREE.Mesh(new THREE.CapsuleGeometry(1.35, 6.5, 10, 28), white);
        tank.rotation.z = Math.PI / 2;
        tank.position.set(23, 1.9, -6.5);
        tank.castShadow = true;
        tank.receiveShadow = true;
        this.scene.add(tank);
        const stripe = new THREE.Mesh(new THREE.CylinderGeometry(1.37, 1.37, 0.6, 28, 1, true), this.glowMat(0xff7a1a, 0.15, 0.8));
        stripe.rotation.z = Math.PI / 2;
        stripe.position.set(23, 1.9, -6.5);
        this.scene.add(stripe);
        const sup = this.std(0x4a5163, 0.6);
        for (const dx of [-2.4, 2.4]) this.box(0.5, 1.0, 2.2, sup, 23 + dx, 0.5, -6.5);
        this.box(0.3, 0.5, 0.3, sup, 23, 3.4, -6.5);

        // jaula de balones
        const cyl = this.std(0xd9dde6, 0.35, 0.3);
        const cap = this.std(0xff7a1a, 0.5);
        for (let i = 0; i < 4; i++) {
            for (let j = 0; j < 2; j++) {
                const x = 13.6 + i * 0.5;
                const z = -9.4 + j * 0.5;
                const c = new THREE.Mesh(new THREE.CylinderGeometry(0.19, 0.19, 1.25, 16), cyl);
                c.position.set(x, 0.65, z);
                c.castShadow = true;
                this.scene.add(c);
                const t = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.1, 0.15, 10), cap);
                t.position.set(x, 1.33, z);
                this.scene.add(t);
            }
        }
        const frame = this.std(0x6d7487, 0.5, 0.4);
        for (const [x, z] of [[13.35, -9.65], [15.35, -9.65], [13.35, -8.65], [15.35, -8.65]]) this.box(0.06, 1.7, 0.06, frame, x, 0.85, z, this.scene, false);
        this.box(2.1, 0.06, 1.1, frame, 14.35, 1.7, -9.15, this.scene, false);
    }

    // ---------------------------------------------------------------- camioneta
    private buildCar() {
        const car = new THREE.Group();
        const shape = new THREE.Shape();
        shape.moveTo(-2.4, 0.35);
        shape.lineTo(-2.4, 1.0);
        shape.quadraticCurveTo(-2.4, 1.25, -2.0, 1.3);
        shape.lineTo(-1.2, 1.4);
        shape.lineTo(-0.7, 2.0);
        shape.quadraticCurveTo(-0.5, 2.1, -0.2, 2.1);
        shape.lineTo(1.55, 2.1);
        shape.quadraticCurveTo(1.8, 2.1, 1.95, 1.9);
        shape.lineTo(2.3, 1.2);
        shape.quadraticCurveTo(2.45, 1.0, 2.45, 0.8);
        shape.lineTo(2.45, 0.35);
        shape.closePath();
        const geo = new THREE.ExtrudeGeometry(shape, { depth: 1.7, bevelEnabled: true, bevelThickness: 0.1, bevelSize: 0.1, bevelSegments: 4, curveSegments: 12 });
        geo.translate(0, 0, -0.85);
        const body = new THREE.Mesh(geo, new THREE.MeshStandardMaterial({ color: 0xc9ced8, roughness: 0.25, metalness: 0.7 }));
        body.castShadow = true;
        car.add(body);

        const glass = new THREE.MeshStandardMaterial({ color: 0x1a2433, roughness: 0.08, metalness: 0.9 });
        const gs = new THREE.Shape();
        gs.moveTo(-1.0, 1.45);
        gs.lineTo(-0.62, 1.95);
        gs.lineTo(1.5, 1.95);
        gs.lineTo(1.9, 1.45);
        gs.closePath();
        const gg = new THREE.ExtrudeGeometry(gs, { depth: 1.74, bevelEnabled: false });
        gg.translate(0, 0, -0.87);
        car.add(new THREE.Mesh(gg, glass));

        const tire = new THREE.MeshStandardMaterial({ color: 0x101218, roughness: 0.9 });
        const rim = this.std(0xcfd3dc, 0.3, 0.8);
        for (const x of [-1.5, 1.5]) {
            for (const z of [-0.88, 0.88]) {
                const t = new THREE.Mesh(new THREE.CylinderGeometry(0.42, 0.42, 0.3, 24), tire);
                t.rotation.x = Math.PI / 2;
                t.position.set(x, 0.42, z);
                t.castShadow = true;
                car.add(t);
                const r = new THREE.Mesh(new THREE.CylinderGeometry(0.24, 0.24, 0.32, 18), rim);
                r.rotation.x = Math.PI / 2;
                r.position.set(x, 0.42, z);
                car.add(r);
            }
        }
        const head = this.glowMat(0xfff6d6, 0.3, 2.2);
        const tail = this.glowMat(0xff3b30, 0.4, 1.6);
        for (const z of [-0.6, 0.6]) {
            this.box(0.1, 0.18, 0.4, head, 2.5, 0.82, z, car, false);
            this.box(0.1, 0.18, 0.4, tail, -2.46, 0.95, z, car, false);
        }
        car.position.set(4.5, 0, 4.4);
        car.rotation.y = -0.05;
        this.scene.add(car);

        const pl = new THREE.SpotLight(0xfff0d0, 0, 22, 0.5, 0.6, 1.5);
        pl.position.set(4.5 + 2.4, 0.9, 4.4);
        pl.target.position.set(14, 0, 4.4);
        this.scene.add(pl, pl.target);
        this.nightLights.push({ light: pl as unknown as THREE.PointLight, night: 30 });
    }

    // ---------------------------------------------------------------- postes de luz
    private buildLightPoles() {
        const metal = this.std(0x4b5263, 0.5, 0.5);
        for (const x of [-24, 26]) {
            this.box(0.22, 9, 0.22, metal, x, 4.5, 10, this.scene);
            this.box(0.14, 0.14, 2.4, metal, x, 9.0, 10 - 1.1, this.scene, false);
            this.box(0.5, 0.18, 0.9, this.glowMat(0xfff3d0, 0.3, 2.2), x, 8.88, 10 - 2.2, this.scene, false);
            this.addNightLight(x, 8.5, 8, 0xffe9bd, 45, 30);
        }
    }

    // ---------------------------------------------------------------- paisaje
    private buildScenery() {
        const r = seeded(99);
        for (let i = 0; i < 17; i++) {
            const x = -330 + i * 40 + (r() - 0.5) * 30;
            const h = 34 + r() * 46;
            const rad = 36 + r() * 30;
            const z = -250 - r() * 70;
            const mat = new THREE.MeshStandardMaterial({ color: 0x6f88a8, roughness: 1, flatShading: true });
            const m = new THREE.Mesh(new THREE.ConeGeometry(rad, h, 6 + Math.floor(r() * 3)), mat);
            m.position.set(x, h / 2 - 2, z);
            m.rotation.y = r() * 3;
            this.scene.add(m);
            this.mountainMats.push(mat);
            const capH = h * 0.2;
            const snow = new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.9, flatShading: true });
            const cap = new THREE.Mesh(new THREE.ConeGeometry(rad * 0.2 + 0.4, capH, m.geometry.parameters.radialSegments), snow);
            cap.position.set(x, h - capH / 2 - 2 + 0.2, z);
            cap.rotation.y = m.rotation.y;
            this.scene.add(cap);
            this.snowMats.push(snow);
        }
        // colinas bajas
        const hillMat = new THREE.MeshStandardMaterial({ color: 0x59765c, roughness: 1, flatShading: true });
        this.mountainMats.push(hillMat);
        for (let i = 0; i < 14; i++) {
            const m = new THREE.Mesh(new THREE.SphereGeometry(40 + r() * 30, 14, 8, 0, Math.PI * 2, 0, Math.PI / 2), hillMat);
            m.position.set(-300 + i * 46 + r() * 20, -2, -160 - r() * 20);
            m.scale.y = 0.45;
            this.scene.add(m);
        }
        // árboles detrás de la tienda
        this.treeMat = new THREE.MeshStandardMaterial({ color: 0x3f6b4a, roughness: 0.9, flatShading: true });
        const trunk = this.std(0x4a3626, 0.9);
        for (let i = 0; i < 42; i++) {
            const x = -70 + i * 3.4 + (r() - 0.5) * 3;
            if (Math.abs(x) < 20 && r() > 0.4) continue;
            const z = -26 - r() * 18;
            const s = 0.8 + r() * 1.2;
            const g = new THREE.Group();
            g.position.set(x, 0, z);
            const t = new THREE.Mesh(new THREE.CylinderGeometry(0.2 * s, 0.28 * s, 1.6 * s, 6), trunk);
            t.position.y = 0.8 * s;
            g.add(t);
            for (let c = 0; c < 3; c++) {
                const cone = new THREE.Mesh(new THREE.ConeGeometry((2.0 - c * 0.5) * s, 3 * s, 7), this.treeMat);
                cone.position.y = (2.2 + c * 1.5) * s;
                cone.castShadow = true;
                g.add(cone);
            }
            this.scene.add(g);
        }
        // piso de tierra detrás de la tienda
        const dirt = new THREE.Mesh(new THREE.PlaneGeometry(400, 80), new THREE.MeshStandardMaterial({ color: 0x4d5a45, roughness: 1 }));
        dirt.rotation.x = -Math.PI / 2;
        dirt.position.set(0, 0.005, -30);
        this.scene.add(dirt);
        this.mountainMats.push(dirt.material as THREE.MeshStandardMaterial);
    }


    // ---------------------------------------------------------------- primer plano
    /** Pilas de balones de GLP en V: tapan la base de la palabra gigante, como las rocas del original. */
    private buildForeground() {
        const geo = new THREE.CylinderGeometry(0.16, 0.16, 0.8, 14);
        const capGeo = new THREE.CylinderGeometry(0.07, 0.09, 0.12, 8);
        const palette = [0xe3e6ee, 0xff7a1a, 0x3f7bff, 0xe3e6ee, 0xf2c230].map((c) => new THREE.Color(c));
        const r = seeded(5);
        for (const side of [-1, 1]) {
            const items: { x: number; y: number; z: number }[] = [];
            for (let i = 0; i < 40; i++) {
                const x = 1.3 + i * 0.34;
                const layers = i < 12 ? 1 : i < 26 ? 2 : 3;
                for (let row = 0; row < 2; row++) for (let l = 0; l < layers; l++) items.push({ x: x * side, y: 0.4 + l * 0.86, z: 19.8 + row * 0.36 });
            }
            const mat = new THREE.MeshStandardMaterial({ roughness: 0.35, metalness: 0.35 });
            const body = new THREE.InstancedMesh(geo, mat, items.length);
            const cap = new THREE.InstancedMesh(capGeo, this.std(0x55607a, 0.5, 0.5), items.length);
            const m4 = new THREE.Matrix4();
            items.forEach((it, i) => {
                m4.makeTranslation(it.x, it.y, it.z);
                body.setMatrixAt(i, m4);
                body.setColorAt(i, palette[Math.floor(r() * palette.length)]);
                m4.makeTranslation(it.x, it.y + 0.45, it.z);
                cap.setMatrixAt(i, m4);
            });
            body.castShadow = true;
            body.receiveShadow = true;
            const g = new THREE.Group();
            g.add(body, cap);
            const pallet = new THREE.Mesh(new THREE.BoxGeometry(14.4, 0.14, 1.2), this.std(0x8a6a45, 0.9));
            pallet.position.set(side * 8.1, 0.07, 20.0);
            g.add(pallet);
            this.scene.add(g);
            if (side < 0) this.moundGroupL = g;
            else this.moundGroupR = g;
        }
    }

    // ---------------------------------------------------------------- palabra gigante
    private async buildWord() {
        try {
            await document.fonts.load(`700 200px "Instrument Sans"`);
        } catch {
            /* usa la fuente de respaldo */
        }
        const text = 'ANDINA';
        const size = 260;
        const probe = document.createElement('canvas').getContext('2d')!;
        probe.font = `700 ${size}px ${FONT}`;
        const widths = [...text].map((ch) => probe.measureText(ch).width);
        const track = -0.035 * size;
        const total = widths.reduce((a, b) => a + b, 0) + track * (text.length - 1);
        const worldH = 9;
        const unit = worldH / (size * 1.25);
        let cursor = -total / 2;
        [...text].forEach((ch, i) => {
            const w = widths[i];
            const tex = canvasTexture(Math.ceil(w + 40), Math.ceil(size * 1.25), (c) => {
                c.font = `700 ${size}px ${FONT}`;
                c.textBaseline = 'alphabetic';
                c.fillStyle = '#fff';
                c.fillText(ch, 20, size * 1.0);
            });
            const mat = new THREE.MeshBasicMaterial({ map: tex, transparent: true, depthWrite: false, fog: false, toneMapped: false, opacity: 0 });
            const mesh = new THREE.Mesh(new THREE.PlaneGeometry((w + 40) * unit, size * 1.25 * unit), mat);
            mesh.position.set((cursor + w / 2) * unit, 0, 14);
            mesh.renderOrder = -1;
            mesh.userData.baseY = 3.1;
            this.scene.add(mesh);
            this.wordMats.push(mat);
            this.wordMeshes.push(mesh);
            this.letters[i] = this.letters[i] ?? { o: 0, y: 0 };
            cursor += w + track;
        });
    }

    // ---------------------------------------------------------------- bucle
    resize() {
        const w = this.canvas.clientWidth || window.innerWidth;
        const h = this.canvas.clientHeight || window.innerHeight;
        this.w = w;
        this.h = h;
        this.renderer.setSize(w, h, false);
        this.composer.setSize(w, h);
        this.bloom.resolution.set(w / 2, h / 2);
        this.camera.aspect = w / h;
        this.camera.updateProjectionMatrix();
    }

    private loop() {
        this.raf = requestAnimationFrame(this.loop);
        if (!this.running) return;
        this.update();
        this.composer.render();
    }

    private update() {
        const k = this.k;
        const p = this.cam;
        const day = 1 - k;

        // cámara: arco de la vista frontal a tres cuartos
        const ang = lerp(0, -0.6, p);
        const R = lerp(37, 33, p);
        const height = lerp(2.4, 4.2, p);
        const tx = lerp(0, -2, p);
        const ty = lerp(4.3, 3.9, p);
        const intro = 1 - (1 - this.intro) ** 1;
        const dolly = 1 + 0.32 * (1 - intro);
        this.camera.position.set(Math.sin(ang) * R + this.pointer.x * 0.8 * (1 - p), height + this.pointer.y * 0.4 * (1 - p), Math.cos(ang) * R);
        this.camera.lookAt(tx, ty, 0);
        const aspect = this.w / this.h;
        const baseFov = lerp(38, 34, p);
        const widen = Math.max(1, 1.7 / aspect);
        const fov = (2 * Math.atan(Math.tan((baseFov * Math.PI) / 360) * widen)) * (180 / Math.PI);
        this.camera.fov = fov / dolly;
        this.camera.updateProjectionMatrix();

        // cielo
        const u = this.skyMat.uniforms;
        u.top.value.set(0x3f86cf).lerp(this.tmpA.set(0x050a1a), k);
        u.mid.value.set(0x9cc4e8).lerp(this.tmpA.set(0x13203f), k);
        u.hor.value.set(0xf6e6cc).lerp(this.tmpA.set(0x3a4870), k);
        (this.scene.fog as THREE.FogExp2).color.copy(u.hor.value).lerp(this.tmpB.set(0x9fb0c4), day * 0.25);
        (this.scene.fog as THREE.FogExp2).density = lerp(0.0030, 0.0052, k);
        (this.stars.material as THREE.PointsMaterial).opacity = Math.max(0, k * 1.3 - 0.3);
        this.sunSprite.material.opacity = day;
        this.moonSprite.material.opacity = k;
        for (const c of this.clouds) {
            c.material.color.set(0xffffff).lerp(this.tmpA.set(0x4a5780), k);
            c.material.opacity = lerp(0.5, 0.3, k);
        }

        // luces
        this.hemi.color.set(0xdfeaff).lerp(this.tmpA.set(0x5a6fa8), k);
        this.hemi.groundColor.set(0x6d6a60).lerp(this.tmpA.set(0x141a2c), k);
        this.hemi.intensity = lerp(1.15, 0.62, k);
        this.sun.color.set(0xfff0d2).lerp(this.tmpA.set(0x8fa8ff), k);
        this.sun.intensity = lerp(2.6, 0.45, k);
        this.renderer.toneMappingExposure = lerp(1.0, 1.1, k);
        this.bloom.strength = lerp(0.1, 0.32, k);
        this.bloom.threshold = lerp(1.2, 1.0, k);

        for (const g of this.glow) {
            g.mat.emissiveIntensity = lerp(g.day, g.night, k);
            if (g.dayColor && g.nightColor) {
                g.mat.emissive.copy(g.dayColor).lerp(g.nightColor, k);
                g.mat.color.copy(g.dayColor).lerp(g.nightColor, k);
            }
        }
        for (const l of this.nightLights) l.light.intensity = l.night * k;

        // materiales del entorno
        for (const m of this.mountainMats) m.color.set(m === this.mountainMats[this.mountainMats.length - 1] ? 0x4d5a45 : 0x6f88a8).lerp(this.tmpA.set(0x141f38), k * 0.9);
        for (const m of this.snowMats) m.color.set(0xffffff).lerp(this.tmpA.set(0x44557e), k);
        this.treeMat.color.set(0x3f6b4a).lerp(this.tmpA.set(0x0d1a18), k * 0.85);
        this.asphalt.color.set(0x4b515f).lerp(this.tmpA.set(0x262d40), k);

        if (this.moundGroupL) this.moundGroupL.position.x = -this.moundL * 34;
        if (this.moundGroupR) this.moundGroupR.position.x = this.moundR * 34;

        // palabra gigante
        this.wordMats.forEach((m, i) => {
            const L = this.letters[i];
            if (!L) return;
            m.color.set(0xffffff).lerp(this.tmpA.set(0xffd9b0), k);
            m.opacity = L.o * lerp(0.92, 0.82, k);
            this.wordMeshes[i].position.y = (this.wordMeshes[i].userData.baseY as number) - L.y;
        });
    }

    dispose() {
        cancelAnimationFrame(this.raf);
        document.removeEventListener('visibilitychange', this.visibleHandler);
        this.composer.dispose();
        this.renderer.dispose();
        this.scene.traverse((o) => {
            const m = o as THREE.Mesh;
            m.geometry?.dispose?.();
        });
    }
}
