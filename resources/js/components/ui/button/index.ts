import { cva, type VariantProps } from 'class-variance-authority';

export { default as Button } from './Button.vue';

export const buttonVariants = cva(
    'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg text-[13px] font-semibold ring-offset-background transition-[background-color,box-shadow,transform,border-color] duration-150 focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-primary/25 active:scale-[0.97] disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:size-[15px] [&_svg]:shrink-0',
    {
        variants: {
            variant: {
                default: 'bg-gradient-to-b from-[#24997c] to-[#146553] text-white shadow-[0_8px_24px_-6px_rgb(24_127_101/0.35)] hover:from-[#48b594] hover:to-[#187f65]',
                destructive: 'bg-gradient-to-b from-[#d0504c] to-[#8f2e2c] text-white shadow-[0_8px_24px_-6px_rgb(208_80_76/0.35)] hover:from-[#da6360] hover:to-[#b33d3a]',
                outline: 'border border-input bg-card text-foreground hover:bg-muted',
                secondary: 'bg-muted text-foreground hover:bg-input/60',
                ghost: 'text-[#5a625c] hover:bg-muted hover:text-foreground dark:text-muted-foreground',
                link: 'text-primary underline-offset-4 hover:underline',
            },
            size: {
                default: 'h-10 px-4',
                sm: 'h-8 px-3 text-xs',
                lg: 'h-11 px-6',
                icon: 'size-10',
            },
        },
        defaultVariants: {
            variant: 'default',
            size: 'default',
        },
    },
);

export type ButtonVariants = VariantProps<typeof buttonVariants>;
