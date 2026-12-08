import * as React from 'react';
import { cva } from 'class-variance-authority';
import { cn } from '@/lib/utils';

const alertVariants = cva(
    'relative w-full animate-slide-in rounded-lg border px-4 py-3 text-sm [&>svg+div]:translate-y-[-2px] [&>svg]:absolute [&>svg]:top-3.5 [&>svg]:left-4 [&>svg]:text-foreground [&>svg~*]:pl-7',
    {
        variants: {
            variant: {
                default: 'border-border bg-card text-foreground',
                destructive: 'border-destructive/35 bg-destructive/10 text-destructive [&>svg]:text-destructive',
                success: 'border-success/35 bg-success/10 text-foreground [&>svg]:text-success',
                info: 'border-info/35 bg-info/10 text-foreground [&>svg]:text-info',
            },
        },
        defaultVariants: {
            variant: 'default',
        },
    },
);

function Alert({ className, variant, ...props }) {
    return <div role="alert" className={cn(alertVariants({ variant }), className)} {...props} />;
}

function AlertTitle({ className, ...props }) {
    return <h5 className={cn('mb-1 font-semibold leading-none tracking-tight', className)} {...props} />;
}

function AlertDescription({ className, ...props }) {
    return <div className={cn('text-sm leading-relaxed', className)} {...props} />;
}

export { Alert, AlertTitle, AlertDescription };
