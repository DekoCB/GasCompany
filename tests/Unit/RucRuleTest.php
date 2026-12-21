<?php

namespace Tests\Unit;

use App\Shared\Rules\Ruc;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RucRuleTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function validRucs(): array
    {
        return [
            'Envasadora Andina (cotización 00001142)' => ['20415747986'],
            'Leongrup S.A.C. (cotización 00001142)' => ['20612278611'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function invalidRucs(): array
    {
        return [
            'dígito verificador incorrecto' => ['20415747987'],
            'muy corto' => ['2041574798'],
            'muy largo' => ['204157479860'],
            'con letras' => ['2041574798A'],
            'prefijo inexistente' => ['30415747986'],
            'vacío' => [''],
            'con espacios' => ['20415 47986'],
        ];
    }

    #[DataProvider('validRucs')]
    public function test_acepta_rucs_validos(string $ruc): void
    {
        $this->assertTrue(Ruc::isValid($ruc));
    }

    #[DataProvider('invalidRucs')]
    public function test_rechaza_rucs_invalidos(string $ruc): void
    {
        $this->assertFalse(Ruc::isValid($ruc));
    }

    public function test_la_regla_de_validacion_reporta_el_error(): void
    {
        $messages = [];
        (new Ruc)->validate('ruc', '11111111111', function (string $message) use (&$messages): void {
            $messages[] = $message;
        });

        $this->assertCount(1, $messages);
    }
}
