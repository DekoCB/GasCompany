import { cva, type VariantProps } from 'class-variance-authority';

export { default as Badge } from './Badge.vue';

export const badgeVariants = cva(
    'inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap transition-colors',
    {
        variants: {
            variant: {
                default: 'border-transparent bg-primary/10 text-blue-700 dark:bg-primary/20 dark:text-blue-300',
                secondary: 'border-transparent bg-secondary text-secondary-foreground',
                success: 'border-transparent bg-success/15 text-success dark:text-green-400',
                warning: 'border-transparent bg-warning/15 text-warning dark:text-amber-400',
                destructive: 'border-transparent bg-destructive/10 text-destructive dark:text-red-400',
                outline: 'text-foreground',
            },
        },
        defaultVariants: {
            variant: 'default',
        },
    },
);

export type BadgeVariants = VariantProps<typeof badgeVariants>;
