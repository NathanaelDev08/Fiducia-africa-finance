import { Link } from '@inertiajs/react';
import { Fragment, ReactNode } from 'react';

function renderInline(text: string): ReactNode[] {
    const parts = text.split(/(\*\*[^*]+\*\*|`[^`]+`)/g);
    return parts.map((part, index) => {
        if (part.startsWith('**') && part.endsWith('**') && part.length > 4) {
            return (
                <strong key={index} className="font-semibold text-slate-900 dark:text-white">
                    {part.slice(2, -2)}
                </strong>
            );
        }
        if (part.startsWith('`') && part.endsWith('`') && part.length > 2) {
            const inner = part.slice(1, -1);
            if (inner.startsWith('/') && !inner.startsWith('//')) {
                return (
                    <Link
                        key={index}
                        href={inner}
                        className="mx-0.5 inline-block rounded bg-brand-navy/10 px-1.5 py-0.5 font-mono text-[11px] font-medium text-brand-navy underline decoration-brand-navy/40 hover:bg-brand-navy/20 dark:bg-brand-gold/20 dark:text-brand-gold"
                    >
                        {inner}
                    </Link>
                );
            }
            return (
                <code
                    key={index}
                    className="mx-0.5 rounded bg-slate-200/70 px-1 py-0.5 font-mono text-[11px] text-slate-800 dark:bg-gray-600 dark:text-gray-100"
                >
                    {inner}
                </code>
            );
        }
        return <Fragment key={index}>{part}</Fragment>;
    });
}

export default function ChatMarkdown({ content }: { content: string }) {
    const lines = content.split(/\r?\n/);
    const blocks: ReactNode[] = [];
    let listItems: string[] = [];

    const flushList = (keyPrefix: string) => {
        if (listItems.length === 0) return;
        blocks.push(
            <ul key={`${keyPrefix}-list`} className="my-1.5 space-y-1 pl-4 list-disc marker:text-brand-navy dark:marker:text-brand-gold">
                {listItems.map((item, idx) => (
                    <li key={idx} className="leading-5">
                        {renderInline(item)}
                    </li>
                ))}
            </ul>,
        );
        listItems = [];
    };

    lines.forEach((rawLine, idx) => {
        const line = rawLine.trim();
        if (line === '') {
            flushList(`empty-${idx}`);
            return;
        }
        if (line.startsWith('### ')) {
            flushList(`h3-${idx}`);
            blocks.push(
                <h3 key={`h3-${idx}`} className="mb-1.5 mt-1 text-[13px] font-bold text-brand-navy dark:text-brand-gold">
                    {renderInline(line.slice(4))}
                </h3>,
            );
            return;
        }
        if (line.startsWith('- ') || line.startsWith('* ')) {
            listItems.push(line.slice(2));
            return;
        }

        flushList(`p-${idx}`);
        blocks.push(
            <p key={`p-${idx}`} className="my-1 leading-5">
                {renderInline(line)}
            </p>,
        );
    });

    flushList('end');

    return <div className="space-y-0.5">{blocks}</div>;
}
