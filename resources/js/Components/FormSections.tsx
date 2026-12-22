import { ReactNode, useEffect, useId, useRef, useState } from 'react';
import { flushSync } from 'react-dom';
import { ChevronDown } from 'lucide-react';
import { useTranslation } from '@/lib/i18n';

export interface FormSectionDefinition {
    title: string;
    description?: string;
    content: ReactNode;
}

export default function FormSections({ sections }: { sections: FormSectionDefinition[] }) {
    const { t } = useTranslation();
    const componentId = useId().replace(/:/g, '');
    const rootRef = useRef<HTMLDivElement>(null);
    const [activeIndex, setActiveIndex] = useState(0);
    const [expandedSections, setExpandedSections] = useState<Set<number>>(() => new Set([0]));
    const [completion, setCompletion] = useState(0);

    if (sections.length === 0) {
        return null;
    }

    const sectionProgress = ((activeIndex + 1) / sections.length) * 100;

    const updateCompletion = () => {
        const root = rootRef.current;
        if (!root) return;
        const controls = Array.from(root.closest('form')?.querySelectorAll<HTMLElement>(
            'input:not([type="button"]):not([type="submit"]):not([type="hidden"]):not([readonly]), select, textarea'
        ) ?? []).filter((control) => {
            if (control instanceof HTMLInputElement && (control.type === 'checkbox' || control.type === 'radio')) {
                return control.type === 'checkbox';
            }
            return control.offsetParent !== null || control === document.activeElement;
        });
        if (controls.length === 0) {
            setCompletion(0);
            return;
        }
        const filled = controls.filter((control) => {
            if (control instanceof HTMLInputElement) {
                if (control.type === 'checkbox') return control.checked;
                return control.value.trim() !== '';
            }
            if (control instanceof HTMLSelectElement) return control.value !== '';
            if (control instanceof HTMLTextAreaElement) return control.value.trim() !== '';
            return false;
        }).length;
        setCompletion(Math.round((filled / controls.length) * 100));
    };

    useEffect(() => {
        const frame = window.requestAnimationFrame(updateCompletion);
        return () => window.cancelAnimationFrame(frame);
    }, []);

    const toggleSection = (index: number) => {
        setActiveIndex(index);
        setExpandedSections((expanded) => {
            const next = new Set(expanded);
            if (next.has(index)) {
                next.delete(index);
            } else {
                next.add(index);
            }
            return next;
        });
    };

    return (
        <div
            ref={rootRef}
            className="space-y-4"
            onInputCapture={updateCompletion}
            onChangeCapture={updateCompletion}
            onInvalidCapture={(event) => {
                if (!(event.target instanceof HTMLElement)) {
                    return;
                }
                const section = event.target.closest<HTMLElement>('[data-form-section-index]');
                const invalidIndex = Number(section?.dataset.formSectionIndex);
                if (Number.isInteger(invalidIndex) && invalidIndex >= 0) {
                    flushSync(() => {
                        setActiveIndex(invalidIndex);
                        setExpandedSections(new Set(sections.map((_, sectionIndex) => sectionIndex)));
                    });
                }
            }}
        >
            <div className="rounded-2xl border border-brand-navy/10 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div className="mb-3 flex items-center justify-between gap-3">
                    <div>
                        <p className="text-sm font-semibold text-brand-navy dark:text-brand-gold">{t('Progression du formulaire')}</p>
                        <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {t('Section')} {activeIndex + 1} {t('sur')} {sections.length} · {t(sections[activeIndex]?.title ?? '')}
                        </p>
                    </div>
                    <span className="rounded-full bg-brand-navy-light px-3 py-1 text-sm font-semibold text-brand-navy dark:bg-gray-700 dark:text-brand-gold">
                        {completion > 0 ? `${completion} % renseigné` : `${Math.round(sectionProgress)} % section active`}
                    </span>
                </div>
                <div
                    className="h-2 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-700"
                    role="progressbar"
                    aria-label={t('Progression des sections du formulaire')}
                    aria-valuemin={0}
                    aria-valuemax={sections.length}
                    aria-valuenow={activeIndex + 1}
                >
                    <div
                        className="h-full rounded-full bg-brand-gold transition-[width] duration-300"
                        style={{ width: `${completion > 0 ? completion : sectionProgress}%` }}
                    />
                </div>
                <div className="mt-4 flex gap-2 overflow-x-auto pb-1">
                    {sections.map((section, index) => (
                        <button
                            key={`${section.title}-${index}`}
                            type="button"
                            onClick={() => {
                                setActiveIndex(index);
                                setExpandedSections((expanded) => new Set(expanded).add(index));
                            }}
                            aria-current={activeIndex === index ? 'step' : undefined}
                            className={`inline-flex shrink-0 items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition ${
                                activeIndex === index
                                    ? 'bg-brand-navy text-white'
                                    : 'bg-gray-50 text-gray-600 hover:bg-brand-navy-light hover:text-brand-navy dark:bg-gray-700 dark:text-gray-300'
                            }`}
                        >
                            <span className={`flex h-6 w-6 items-center justify-center rounded-full text-xs ${
                                activeIndex === index ? 'bg-brand-gold text-brand-navy' : 'bg-white text-brand-navy dark:bg-gray-600 dark:text-brand-gold'
                            }`}>{index + 1}</span>
                            {t(section.title)}
                        </button>
                    ))}
                </div>
            </div>

            {sections.map((section, index) => {
                const isExpanded = expandedSections.has(index);
                const sectionId = `${componentId}-section-${index}`;
                const headingId = `${sectionId}-heading`;

                return (
                    <section
                        key={`${section.title}-${index}`}
                        data-form-section-index={index}
                        className={`overflow-hidden rounded-2xl border bg-white shadow-sm transition-colors dark:bg-gray-800 ${
                            activeIndex === index ? 'border-brand-navy/40 dark:border-brand-gold/50' : 'border-gray-200 dark:border-gray-700'
                        }`}
                    >
                        <h2 id={headingId}>
                            <button
                                type="button"
                                onClick={() => toggleSection(index)}
                                aria-expanded={isExpanded}
                                aria-controls={sectionId}
                                className="flex w-full items-center gap-4 px-5 py-4 text-left"
                            >
                                <span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-bold ${
                                    activeIndex === index
                                        ? 'bg-brand-navy text-white'
                                        : 'bg-brand-navy-light text-brand-navy dark:bg-gray-700 dark:text-brand-gold'
                                }`}>{String(index + 1).padStart(2, '0')}</span>
                                <span className="min-w-0 flex-1">
                                    <span className="block font-semibold text-gray-900 dark:text-gray-100">{t(section.title)}</span>
                                    {section.description && (
                                        <span className="mt-0.5 block text-sm text-gray-500 dark:text-gray-400">{t(section.description)}</span>
                                    )}
                                </span>
                                <ChevronDown
                                    aria-hidden="true"
                                    className={`h-5 w-5 shrink-0 text-brand-navy transition-transform dark:text-brand-gold ${isExpanded ? 'rotate-180' : ''}`}
                                />
                            </button>
                        </h2>
                        <div
                            id={sectionId}
                            role="region"
                            aria-labelledby={headingId}
                            hidden={!isExpanded}
                            className="border-t border-gray-100 px-5 py-5 dark:border-gray-700"
                        >
                            {section.content}
                        </div>
                    </section>
                );
            })}
        </div>
    );
}
