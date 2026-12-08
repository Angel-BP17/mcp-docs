import * as React from 'react';
import { cva } from 'class-variance-authority';
import { cn } from '@/lib/utils';

const badgeVariants = cva(
    'inline-flex items-center gap-1 rounded-md border px-2.5 py-0.5 text-xs font-semibold transition-colors focus:outline-none focus:ring-2 focus:ring-ring',
    {
        variants: {
            variant: {
                default: 'border-transparent bg-primary text-primary-foreground shadow-xs',
                secondary: 'border-transparent bg-secondary text-secondary-foreground',
                destructive: 'border-destructive/30 bg-destructive/12 text-destructive',
                outline: 'border-border bg-card/60 text-foreground',
                success: 'border-success/30 bg-success/12 text-success',
                warning: 'border-warning/35 bg-warning/14 text-warning',
                info: 'border-info/30 bg-info/12 text-info',
            },
        },
        defaultVariants: {
            variant: 'default',
        },
    },
);

function Badge({ className, variant, ...props }) {
    return <span className={cn(badgeVariants({ variant }), className)} {...props} />;
}

export { Badge, badgeVariants };
