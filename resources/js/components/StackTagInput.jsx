import React, { useMemo, useRef, useState } from 'react';
import { Check, Plus, X } from 'lucide-react';
import { cn } from '@/lib/utils';
import { Badge } from '@/components/ui/badge';

const STACK_SUGGESTIONS = [
    'API Laravel',
    'Web React',
    'Next.js',
    'Vue / Nuxt',
    'Móvil Flutter',
    'React Native',
    'Escritorio Tauri',
    'Escritorio Electron',
    'Node / NestJS',
    'PostgreSQL',
];

function parseStackList(value = '') {
    const seen = new Set();
    const list = [];

    for (const item of String(value || '').split(/[,;|]+/)) {
        const clean = item.trim();
        if (!clean) {
            continue;
        }
        const key = clean.toLowerCase();
        if (!seen.has(key)) {
            seen.add(key);
            list.push(clean);
        }
    }

    return list;
}

export default function StackTagInput({ id = 'stack', value = '', onChange }) {
    const inputRef = useRef(null);
    const [draft, setDraft] = useState('');

    const tags = useMemo(() => parseStackList(value), [value]);

    const commitTags = (nextTags) => {
        onChange(nextTags.join(', '));
    };

    const addTag = (raw) => {
        const incoming = parseStackList(raw);
        if (incoming.length === 0) {
            return;
        }

        const existingKeys = new Set(tags.map((t) => t.toLowerCase()));
        const merged = [...tags];

        for (const item of incoming) {
            if (!existingKeys.has(item.toLowerCase())) {
                existingKeys.add(item.toLowerCase());
                merged.push(item);
            }
        }

        commitTags(merged);
        setDraft('');
    };

    const removeTag = (tagToRemove) => {
        commitTags(tags.filter((t) => t.toLowerCase() !== tagToRemove.toLowerCase()));
    };

    const toggleSuggestion = (suggestion) => {
        const exists = tags.some((t) => t.toLowerCase() === suggestion.toLowerCase());
        if (exists) {
            removeTag(suggestion);
        } else {
            commitTags([...tags, suggestion]);
        }
    };

    const handleKeyDown = (e) => {
        if (e.key === 'Enter' || e.key === ',') {
            e.preventDefault();
            if (draft.trim()) {
                addTag(draft);
            }
            return;
        }

        if (e.key === 'Tab' && draft.trim()) {
            e.preventDefault();
            addTag(draft);
            return;
        }

        if (e.key === 'Backspace' && draft === '' && tags.length > 0) {
            e.preventDefault();
            commitTags(tags.slice(0, -1));
        }
    };

    const handlePaste = (e) => {
        const pasted = e.clipboardData?.getData('text') ?? '';
        if (/[,;|]/.test(pasted)) {
            e.preventDefault();
            addTag(pasted);
        }
    };

    return (
        <div className="flex flex-col gap-2.5">
            <div
                onClick={() => inputRef.current?.focus()}
                className="flex min-h-10 w-full cursor-text flex-wrap items-center gap-1.5 rounded-md border border-input bg-card px-2.5 py-1.5 shadow-xs transition-colors focus-within:ring-2 focus-within:ring-ring"
            >
                {tags.map((tag) => (
                    <Badge key={tag} variant="secondary" className="gap-1 py-0.5 pr-1 pl-2.5 font-medium">
                        <span>{tag}</span>
                        <button
                            type="button"
                            onClick={(e) => {
                                e.stopPropagation();
                                removeTag(tag);
                            }}
                            aria-label={`Quitar ${tag}`}
                            className="rounded-sm p-0.5 text-muted-foreground transition-colors hover:bg-background/60 hover:text-foreground cursor-pointer"
                        >
                            <X className="size-3" />
                        </button>
                    </Badge>
                ))}

                <input
                    ref={inputRef}
                    id={id}
                    type="text"
                    value={draft}
                    onChange={(e) => setDraft(e.target.value)}
                    onKeyDown={handleKeyDown}
                    onPaste={handlePaste}
                    onBlur={() => {
                        if (draft.trim()) {
                            addTag(draft);
                        }
                    }}
                    placeholder={tags.length === 0 ? 'Escribe una app o tecnología y presiona Enter...' : 'Agregar otra...'}
                    className="min-w-40 flex-1 bg-transparent py-0.5 text-sm text-foreground placeholder:text-muted-foreground focus:outline-none"
                />

                {draft.trim() !== '' && (
                    <button
                        type="button"
                        onClick={() => addTag(draft)}
                        className="inline-flex cursor-pointer items-center gap-1 rounded bg-primary/12 px-2 py-0.5 text-xs font-medium text-primary hover:bg-primary/20"
                    >
                        <Plus className="size-3" />
                        Agregar
                    </button>
                )}
            </div>

            <div className="flex flex-wrap items-center gap-1.5">
                <span className="mr-1 text-[11px] font-medium text-muted-foreground">Sugerencias rápidas:</span>
                {STACK_SUGGESTIONS.map((item) => {
                    const active = tags.some((t) => t.toLowerCase() === item.toLowerCase());
                    return (
                        <button
                            key={item}
                            type="button"
                            onClick={() => toggleSuggestion(item)}
                            aria-pressed={active}
                            className={cn(
                                'inline-flex cursor-pointer items-center gap-1 rounded-md border px-2 py-0.5 text-xs font-medium transition-colors',
                                active
                                    ? 'border-primary/40 bg-primary/12 text-primary'
                                    : 'border-border bg-muted/40 text-muted-foreground hover:border-primary/35 hover:text-foreground',
                            )}
                        >
                            {active ? <Check className="size-3" /> : <Plus className="size-3" />}
                            <span>{item}</span>
                        </button>
                    );
                })}
            </div>
        </div>
    );
}
