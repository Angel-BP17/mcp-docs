import React, { useState } from 'react';
import { Check, Copy, Square, CheckSquare } from 'lucide-react';
import { cn } from '@/lib/utils';

export function slugifyHeading(text = '') {
    return (
        String(text)
            .replace(/[`*_~[\]()]/g, '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '') || 'seccion'
    );
}

export function extractHeadings(content = '') {
    const lines = String(content).replace(/\r\n/g, '\n').split('\n');
    const headings = [];
    const seen = {};
    let inCode = false;

    for (const line of lines) {
        if (line.trimStart().startsWith('```')) {
            inCode = !inCode;
            continue;
        }

        if (inCode) {
            continue;
        }

        const match = line.match(/^(#{1,3})\s+(.+)$/);
        if (match) {
            const level = match[1].length;
            const rawText = match[2].replace(/[`*_~]/g, '').trim();
            const baseId = slugifyHeading(rawText);
            const count = seen[baseId] || 0;
            seen[baseId] = count + 1;
            const id = count === 0 ? baseId : `${baseId}-${count}`;

            headings.push({ id, level, text: rawText });
        }
    }

    return headings;
}

function isSafeUrl(url = '') {
    const trimmed = String(url).trim();
    return (
        trimmed.startsWith('https://') ||
        trimmed.startsWith('http://') ||
        trimmed.startsWith('mailto:') ||
        trimmed.startsWith('/') ||
        trimmed.startsWith('#')
    );
}

function renderInline(text) {
    if (!text) {
        return null;
    }

    const pattern = /(`[^`]+`|\*\*[^*]+\*\*|\*[^*]+\*|\[[^\]]+\]\([^)]+\))/g;
    const tokens = String(text).split(pattern);

    return tokens.map((token, idx) => {
        if (!token) {
            return null;
        }

        if (token.startsWith('`') && token.endsWith('`') && token.length >= 2) {
            return (
                <code
                    key={idx}
                    className="rounded-md border border-border/70 bg-muted px-1.5 py-0.5 font-mono text-xs font-medium text-primary"
                >
                    {token.slice(1, -1)}
                </code>
            );
        }

        if (token.startsWith('**') && token.endsWith('**') && token.length >= 4) {
            return (
                <strong key={idx} className="font-semibold text-foreground">
                    {token.slice(2, -2)}
                </strong>
            );
        }

        if (token.startsWith('*') && token.endsWith('*') && token.length >= 2) {
            return (
                <em key={idx} className="italic">
                    {token.slice(1, -1)}
                </em>
            );
        }

        const linkMatch = token.match(/^\[([^\]]+)\]\(([^)]+)\)$/);
        if (linkMatch) {
            const [, label, href] = linkMatch;
            if (isSafeUrl(href)) {
                const external = href.startsWith('http://') || href.startsWith('https://');
                return (
                    <a
                        key={idx}
                        href={href}
                        target={external ? '_blank' : undefined}
                        rel={external ? 'noreferrer noopener' : undefined}
                        className="font-medium text-primary underline underline-offset-4 hover:opacity-85"
                    >
                        {label}
                    </a>
                );
            }
            return <span key={idx}>{label}</span>;
        }

        return <React.Fragment key={idx}>{token}</React.Fragment>;
    });
}

function parseTableCells(rowLine) {
    let trimmed = rowLine.trim();
    if (trimmed.startsWith('|')) {
        trimmed = trimmed.slice(1);
    }
    if (trimmed.endsWith('|')) {
        trimmed = trimmed.slice(0, -1);
    }
    return trimmed.split('|').map((cell) => cell.trim());
}

function isTableSeparatorLine(line) {
    if (!line || !line.includes('|')) {
        return false;
    }
    const cells = parseTableCells(line);
    return cells.length > 0 && cells.every((cell) => /^:?-{3,}:?$/.test(cell));
}

function CodeBlock({ lang, code }) {
    const [copied, setCopied] = useState(false);

    const handleCopy = async () => {
        await navigator.clipboard.writeText(code);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    };

    return (
        <div className="my-3.5 overflow-hidden rounded-lg border border-border bg-muted/45">
            <div className="flex items-center justify-between border-b border-border bg-muted/80 px-3 py-1.5">
                <span className="font-mono text-[11px] font-medium text-muted-foreground uppercase">
                    {lang || 'texto'}
                </span>
                <button
                    type="button"
                    onClick={handleCopy}
                    aria-label="Copiar bloque de código"
                    className="inline-flex cursor-pointer items-center gap-1 rounded px-2 py-0.5 text-[11px] font-medium text-muted-foreground transition-colors hover:bg-card hover:text-foreground"
                >
                    {copied ? <Check className="size-3 text-success" /> : <Copy className="size-3" />}
                    <span>{copied ? 'Copiado' : 'Copiar'}</span>
                </button>
            </div>
            <pre className="overflow-x-auto p-3.5 font-mono text-xs leading-relaxed text-foreground">
                <code>{code}</code>
            </pre>
        </div>
    );
}

export default function MarkdownPreview({ content = '', className }) {
    const lines = String(content).replace(/\r\n/g, '\n').split('\n');
    const elements = [];
    const seenHeadingIds = {};
    let i = 0;

    while (i < lines.length) {
        const line = lines[i];

        if (line.trimStart().startsWith('```')) {
            const lang = line.trim().slice(3).trim();
            const codeLines = [];
            i += 1;

            while (i < lines.length && !lines[i].trimStart().startsWith('```')) {
                codeLines.push(lines[i]);
                i += 1;
            }

            i += 1;
            elements.push(<CodeBlock key={`code-${i}`} lang={lang} code={codeLines.join('\n')} />);
            continue;
        }

        if (line.includes('|') && i + 1 < lines.length && isTableSeparatorLine(lines[i + 1])) {
            const headers = parseTableCells(line);
            const alignments = parseTableCells(lines[i + 1]).map((sep) => {
                if (sep.startsWith(':') && sep.endsWith(':')) {
                    return 'text-center';
                }
                if (sep.endsWith(':')) {
                    return 'text-right';
                }
                return 'text-left';
            });

            i += 2;
            const rows = [];

            while (i < lines.length && lines[i].trim() !== '' && lines[i].includes('|')) {
                rows.push(parseTableCells(lines[i]));
                i += 1;
            }

            elements.push(
                <div key={`tbl-${i}`} className="my-4 overflow-x-auto rounded-lg border border-border">
                    <table className="w-full text-sm">
                        <thead className="border-b border-border bg-muted/65">
                            <tr>
                                {headers.map((header, hIdx) => (
                                    <th
                                        key={hIdx}
                                        className={cn(
                                            'px-3.5 py-2.5 text-xs font-semibold tracking-wide text-foreground',
                                            alignments[hIdx] || 'text-left',
                                        )}
                                    >
                                        {renderInline(header)}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border bg-card">
                            {rows.map((row, rIdx) => (
                                <tr key={rIdx} className="transition-colors hover:bg-muted/35">
                                    {headers.map((_, cIdx) => (
                                        <td
                                            key={cIdx}
                                            className={cn(
                                                'px-3.5 py-2 text-xs leading-relaxed text-foreground/90',
                                                alignments[cIdx] || 'text-left',
                                            )}
                                        >
                                            {renderInline(row[cIdx] ?? '')}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>,
            );
            continue;
        }

        if (/^#{1,4}\s+/.test(line)) {
            const match = line.match(/^(#{1,4})\s+(.*)$/);
            const level = match ? match[1].length : 1;
            const headingText = match ? match[2] : line;
            const cleanText = headingText.replace(/[`*_~]/g, '').trim();
            const baseId = slugifyHeading(cleanText);
            const count = seenHeadingIds[baseId] || 0;
            seenHeadingIds[baseId] = count + 1;
            const headingId = count === 0 ? baseId : `${baseId}-${count}`;

            const styles = {
                1: 'mt-4 mb-3 scroll-mt-24 border-b border-border pb-2 text-2xl font-bold tracking-tight text-foreground first:mt-0',
                2: 'mt-6 mb-2.5 scroll-mt-24 text-lg font-semibold tracking-tight text-foreground',
                3: 'mt-4 mb-1.5 scroll-mt-24 text-base font-semibold text-foreground',
                4: 'mt-3 mb-1 scroll-mt-24 text-sm font-semibold text-foreground',
            };

            const Tag = `h${level}`;
            elements.push(
                <Tag key={`h-${i}`} id={headingId} className={styles[level]}>
                    {renderInline(headingText)}
                </Tag>,
            );
            i += 1;
            continue;
        }

        if (/^(-{3,}|\*{3,})$/.test(line.trim())) {
            elements.push(<hr key={`hr-${i}`} className="my-5 border-border" />);
            i += 1;
            continue;
        }

        if (line.trimStart().startsWith('> ')) {
            const quoteLines = [];
            while (i < lines.length && lines[i].trimStart().startsWith('> ')) {
                quoteLines.push(lines[i].trimStart().slice(2));
                i += 1;
            }

            elements.push(
                <blockquote
                    key={`q-${i}`}
                    className="my-3 rounded-r-lg border-l-4 border-primary/60 bg-accent/40 py-2 pr-4 pl-4 text-sm text-muted-foreground"
                >
                    {quoteLines.map((qLine, qIdx) => (
                        <p key={qIdx} className="leading-relaxed">
                            {renderInline(qLine)}
                        </p>
                    ))}
                </blockquote>,
            );
            continue;
        }

        if (/^\s*[-*]\s+/.test(line)) {
            const items = [];
            while (i < lines.length && /^\s*[-*]\s+/.test(lines[i])) {
                const rawItem = lines[i].replace(/^\s*[-*]\s+/, '');
                const taskMatch = rawItem.match(/^\[([ xX])\]\s+(.*)$/);
                if (taskMatch) {
                    items.push({
                        isTask: true,
                        checked: taskMatch[1].toLowerCase() === 'x',
                        text: taskMatch[2],
                    });
                } else {
                    items.push({ isTask: false, text: rawItem });
                }
                i += 1;
            }

            const hasTasks = items.some((it) => it.isTask);

            elements.push(
                <ul
                    key={`ul-${i}`}
                    className={cn(
                        'my-2.5 flex flex-col gap-1.5 text-sm leading-relaxed',
                        hasTasks ? 'list-none pl-1' : 'list-disc pl-5',
                    )}
                >
                    {items.map((item, idx) =>
                        item.isTask ? (
                            <li key={idx} className="flex items-start gap-2">
                                {item.checked ? (
                                    <CheckSquare className="mt-0.5 size-4 shrink-0 text-success" />
                                ) : (
                                    <Square className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                )}
                                <span className={cn(item.checked && 'text-muted-foreground line-through')}>
                                    {renderInline(item.text)}
                                </span>
                            </li>
                        ) : (
                            <li key={idx}>{renderInline(item.text)}</li>
                        ),
                    )}
                </ul>,
            );
            continue;
        }

        if (/^\s*\d+\.\s+/.test(line)) {
            const items = [];
            while (i < lines.length && /^\s*\d+\.\s+/.test(lines[i])) {
                items.push(lines[i].replace(/^\s*\d+\.\s+/, ''));
                i += 1;
            }

            elements.push(
                <ol key={`ol-${i}`} className="my-2.5 flex list-decimal flex-col gap-1.5 pl-5 text-sm leading-relaxed">
                    {items.map((item, idx) => (
                        <li key={idx}>{renderInline(item)}</li>
                    ))}
                </ol>,
            );
            continue;
        }

        if (line.trim() === '') {
            i += 1;
            continue;
        }

        elements.push(
            <p key={`p-${i}`} className="my-2 text-sm leading-relaxed text-foreground/90">
                {renderInline(line)}
            </p>,
        );
        i += 1;
    }

    if (elements.length === 0) {
        return <p className="text-sm text-muted-foreground italic">Sin contenido Markdown para previsualizar.</p>;
    }

    return <div className={cn('max-w-none', className)}>{elements}</div>;
}
