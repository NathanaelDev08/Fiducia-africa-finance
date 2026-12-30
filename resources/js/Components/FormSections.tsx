import { ReactNode, useCallback, useEffect, useId, useRef, useState } from 'react';
import { flushSync } from 'react-dom';
import { Check, ChevronDown } from 'lucide-react';
import { useTranslation } from '@/lib/i18n';

export interface FormSectionDefinition {
    title: string;
    description?: string;
    content: ReactNode;
}

interface SectionStats {
    filled: number;
    total: number;
    percent: number;
}

const CONTROL_SELECTOR =
    'input:not([type="button"]):not([type="submit"]):not([type="reset"]):not([type="hidden"]):not([readonly]):not([disabled]), select:not([disabled]), textarea:not([disabled])';

function measureContainer(container: HTMLElement): { filled: number; total: number } {
    const controls = Array.from(container.querySelectorAll<HTMLElement>(CONTROL_SELECTOR));
    const radioGroups = new Map<string, boolean>();
    let filled = 0;
    let total = 0;

    for (const control of controls) {
        if (control instanceof HTMLInputElement) {
            if (control.type === 'radio') {
                const key = control.name || `__radio_${total}`;
                radioGroups.set(key, (radioGroups.get(key) ?? false) || control.checked);
                continue;
            }
            if (control.type === 'checkbox') {
                // Les cases optionnelles non cochées ne bloquent pas l'atteinte de 100 %.
                if (!control.required && !control.checked) {
                    continue;
                }
                total += 1;
                if (control.checked) {
                    filled += 1;
                }
                continue;
            }
            if (control.type === 'file') {
                total += 1;
                if (control.files && control.files.length > 0) {
                    filled += 1;
                }
                continue;
            }
            total += 1;
            if (control.value.trim() !== '') {
                filled += 1;
            }
            continue;
        }

        if (control instanceof HTMLSelectElement) {
            total += 1;
            if (control.value !== '') {
                filled += 1;
            }
            continue;
        }

        if (control instanceof HTMLTextAreaElement) {
            total += 1;
            if (control.value.trim() !== '') {
                filled += 1;
            }
        }
    }

    for (const isChecked of radioGroups.values()) {
        total += 1;
        if (isChecked) {
            filled += 1;
        }
    }

    return { filled, total };
}

function statsEqual(a: SectionStats[], b: SectionStats[]): boolean {
    if (a.length !== b.length) return false;
    for (let i = 0; i < a.length; i += 1) {
        if (a[i].filled !== b[i].filled || a[i].total !== b[i].total) {
            return false;
        }
    }
    return true;
}

export default function FormSections({ sections }: { sections: FormSectionDefinition[] }) {
    const { t } = useTranslation();
    const componentId = useId().replace(/:/g, '');
    const rootRef = useRef<HTMLDivElement>(null);
    const rafRef = useRef<number | null>(null);
    const [activeIndex, setActiveIndex] = useState(0);
    const [expandedSections, setExpandedSections] = useState<Set<number>>(() => new Set([0]));
    const [sectionStats, setSectionStats] = useState<SectionStats[]>(() =>
        sections.map(() => ({ filled: 0, total: 0, percent: 0 }))
    );

    const measureAll = useCallback(() => {
        const root = rootRef.current;
        if (!root) return;

        const nextStats: SectionStats[] = sections.map((_, index) => {
            const sectionEl = root.querySelector<HTMLElement>(`[data-form-section-index="${index}"]`);
            if (!sectionEl) {
                return { filled: 0, total: 0, percent: 0 };
            }
            const { filled, total } = measureContainer(sectionEl);
            const percent = total > 0 ? Math.round((filled / total) * 100) : 0;
            return { filled, total, percent };
        });

        setSectionStats((previous) => (statsEqual(previous, nextStats) ? previous : nextStats));
    }, [sections.length]);

    const scheduleMeasure = useCallback(() => {
        if (rafRef.current !== null) {
            window.cancelAnimationFrame(rafRef.current);
        }
        rafRef.current = window.requestAnimationFrame(() => {
            rafRef.current = null;
            measureAll();
        });
    }, [measureAll]);

    useEffect(() => {
        scheduleMeasure();

        const root = rootRef.current;
        if (!root || typeof MutationObserver === 'undefined') {
            return () => {
                if (rafRef.current !== null) window.cancelAnimationFrame(rafRef.current);
            };
        }

        const observer = new MutationObserver(() => scheduleMeasure());
        observer.observe(root, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['value', 'checked', 'selected', 'disabled', 'required', 'readonly'],
        });

        return () => {
            observer.disconnect();
            if (rafRef.current !== null) window.cancelAnimationFrame(rafRef.current);
        };
    }, [scheduleMeasure, expandedSections]);

    if (sections.length === 0) {
        return null;
    }

    const totalFilled = sectionStats.reduce((sum, item) => sum + item.filled, 0);
    const totalFields = sectionStats.reduce((sum, item) => sum + item.total, 0);
    const completion = totalFields > 0 ? Math.round((totalFilled / totalFields) * 100) : 0;
    const isComplete = totalFields > 0 && completion === 100;

    const safeActiveIndex = Math.min(activeIndex, sections.length - 1);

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

    const handleFocusCapture = (event: React.FocusEvent<HTMLDivElement>) => {
        if (!(event.target instanceof HTMLElement)) return;
        const section = event.target.closest<HTMLElement>('[data-form-section-index]');
        const focusedIndex = Number(section?.dataset.formSectionIndex);
        if (Number.isInteger(focusedIndex) && focusedIndex >= 0 && focusedIndex < sections.length) {
            setActiveIndex(focusedIndex);
        }
    };

    const handleInvalidCapture = (event: React.FormEvent<HTMLDivElement>) => {
        if (!(event.target instanceof HTMLElement)) return;
        const section = event.target.closest<HTMLElement>('[data-form-section-index]');
        const invalidIndex = Number(section?.dataset.formSectionIndex);
        if (Number.isInteger(invalidIndex) && invalidIndex >= 0) {
            flushSync(() => {
                setActiveIndex(invalidIndex);
                setExpandedSections(new Set(sections.map((_, sectionIndex) => sectionIndex)));
            });
        }
    };

    return (
        <div
            ref={rootRef}
            className="space-y-4"
            onInputCapture={scheduleMeasure}
            onChangeCapture={scheduleMeasure}
            onKeyUpCapture={scheduleMeasure}
            onFocusCapture={handleFocusCapture}
            onResetCapture={scheduleMeasure}
            onInvalidCapture={handleInvalidCapture}
        >
            <div className="rounded-2xl border border-brand-navy/10 bg-white p-5 shadow-sm transition-shadow duration-200 dark:border-gray-700 dark:bg-gray-800">
                <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p className="text-sm font-semibold text-brand-navy dark:text-brand-gold">
                            {t('Progression du formulaire')}
                        </p>
                        <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {t('Section')} {safeActiveIndex + 1} {t('sur')} {sections.length} · {t(sections[safeActiveIndex]?.title ?? '')}
                            {totalFields > 0 && (
                                <span className="ml-2 font-medium text-gray-600 dark:text-gray-300">
                                    ({totalFilled}/{totalFields} {totalFields > 1 ? t('champs') : t('champ')})
                                </span>
                            )}
                        </p>
                    </div>
                    <span
                        className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold transition-all duration-300 ${
                            isComplete
                                ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300'
                                : 'bg-brand-navy-light text-brand-navy dark:bg-gray-700 dark:text-brand-gold'
                        }`}
                    >
                        {isComplete && <Check className="h-4 w-4" aria-hidden="true" />}
                        {totalFields > 0
                            ? `${completion} % ${isComplete ? t('complété') : t('renseigné')}`
                            : `${Math.round(((safeActiveIndex + 1) / sections.length) * 100)} % ${t('section active')}`}
                    </span>
                </div>

                <div
                    className="h-2.5 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-700"
                    role="progressbar"
                    aria-label={t('Progression des champs du formulaire')}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={completion}
                >
                    <div
                        className={`form-progress-fill h-full rounded-full ${
                            isComplete ? 'bg-emerald-500' : 'bg-gradient-to-r from-brand-navy via-brand-gold to-brand-gold'
                        }`}
                        style={{ width: `${completion}%` }}
                    />
                </div>

                <div className="mt-4 flex gap-2 overflow-x-auto pb-1">
                    {sections.map((section, index) => {
                        const stat = sectionStats[index] ?? { filled: 0, total: 0, percent: 0 };
                        const sectionDone = stat.total > 0 && stat.percent === 100;
                        const isActive = safeActiveIndex === index;

                        return (
                            <button
                                key={`${section.title}-${index}`}
                                type="button"
                                onClick={() => {
                                    setActiveIndex(index);
                                    setExpandedSections((expanded) => new Set(expanded).add(index));
                                }}
                                aria-current={isActive ? 'step' : undefined}
                                className={`inline-flex shrink-0 items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition-all duration-200 ${
                                    isActive
                                        ? 'bg-brand-navy text-white shadow-sm'
                                        : sectionDone
                                            ? 'bg-emerald-50 text-emerald-800 hover:bg-emerald-100 dark:bg-emerald-900/30 dark:text-emerald-300'
                                            : 'bg-gray-50 text-gray-600 hover:bg-brand-navy-light hover:text-brand-navy dark:bg-gray-700 dark:text-gray-300'
                                }`}
                            >
                                <span
                                    className={`flex h-6 w-6 items-center justify-center rounded-full text-xs font-semibold transition-colors duration-200 ${
                                        sectionDone
                                            ? 'bg-emerald-500 text-white'
                                            : isActive
                                                ? 'bg-brand-gold text-brand-navy'
                                                : 'bg-white text-brand-navy dark:bg-gray-600 dark:text-brand-gold'
                                    }`}
                                >
                                    {sectionDone ? <Check className="h-3.5 w-3.5" aria-hidden="true" /> : index + 1}
                                </span>
                                <span>{t(section.title)}</span>
                                {stat.total > 0 && (
                                    <span
                                        className={`rounded-full px-1.5 py-0.5 text-[11px] font-semibold leading-none ${
                                            isActive
                                                ? 'bg-white/20 text-white'
                                                : sectionDone
                                                    ? 'bg-emerald-200/70 text-emerald-900 dark:bg-emerald-800/60 dark:text-emerald-200'
                                                    : 'bg-gray-200/70 text-gray-600 dark:bg-gray-600 dark:text-gray-200'
                                        }`}
                                    >
                                        {stat.filled}/{stat.total}
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>
            </div>

            {sections.map((section, index) => {
                const isExpanded = expandedSections.has(index);
                const stat = sectionStats[index] ?? { filled: 0, total: 0, percent: 0 };
                const sectionDone = stat.total > 0 && stat.percent === 100;
                const isActive = safeActiveIndex === index;
                const sectionId = `${componentId}-section-${index}`;
                const headingId = `${sectionId}-heading`;

                return (
                    <section
                        key={`${section.title}-${index}`}
                        data-form-section-index={index}
                        className={`overflow-hidden rounded-2xl border bg-white shadow-sm transition-all duration-200 dark:bg-gray-800 ${
                            isActive
                                ? 'border-brand-navy/40 shadow-md dark:border-brand-gold/50'
                                : 'border-gray-200 hover:border-brand-navy/25 dark:border-gray-700'
                        }`}
                    >
                        <h2 id={headingId} className="relative">
                            <button
                                type="button"
                                onClick={() => toggleSection(index)}
                                aria-expanded={isExpanded}
                                aria-controls={sectionId}
                                className="flex w-full items-center gap-4 px-5 py-4 text-left transition-colors duration-150 hover:bg-gray-50/70 dark:hover:bg-gray-700/40"
                            >
                                <span
                                    className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-bold transition-colors duration-200 ${
                                        sectionDone
                                            ? 'bg-emerald-500 text-white'
                                            : isActive
                                                ? 'bg-brand-navy text-white'
                                                : 'bg-brand-navy-light text-brand-navy dark:bg-gray-700 dark:text-brand-gold'
                                    }`}
                                >
                                    {sectionDone ? <Check className="h-5 w-5" aria-hidden="true" /> : String(index + 1).padStart(2, '0')}
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block font-semibold text-gray-900 dark:text-gray-100">{t(section.title)}</span>
                                    {section.description && (
                                        <span className="mt-0.5 block text-sm text-gray-500 dark:text-gray-400">{t(section.description)}</span>
                                    )}
                                </span>
                                {stat.total > 0 && (
                                    <span
                                        className={`hidden rounded-full px-2.5 py-0.5 text-xs font-semibold sm:inline-flex ${
                                            sectionDone
                                                ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                                                : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'
                                        }`}
                                    >
                                        {stat.percent} %
                                    </span>
                                )}
                                <ChevronDown
                                    aria-hidden="true"
                                    className={`h-5 w-5 shrink-0 text-brand-navy transition-transform duration-200 dark:text-brand-gold ${
                                        isExpanded ? 'rotate-180' : ''
                                    }`}
                                />
                            </button>
                            {stat.total > 0 && (
                                <span
                                    aria-hidden="true"
                                    className="pointer-events-none absolute inset-x-0 bottom-0 h-0.5 bg-gray-100 dark:bg-gray-700"
                                >
                                    <span
                                        className={`block h-full transition-[width,background-color] duration-300 ease-out ${
                                            sectionDone ? 'bg-emerald-500' : 'bg-brand-gold'
                                        }`}
                                        style={{ width: `${stat.percent}%` }}
                                    />
                                </span>
                            )}
                        </h2>
                        <div
                            id={sectionId}
                            role="region"
                            aria-labelledby={headingId}
                            aria-hidden={!isExpanded}
                            ref={(el) => {
                                if (el) {
                                    el.toggleAttribute('inert', !isExpanded);
                                }
                            }}
                            className={`form-section-panel ${isExpanded ? 'is-expanded' : ''}`}
                        >
                            <div className="min-h-0 overflow-hidden">
                                <div className="border-t border-gray-100 px-5 py-5 dark:border-gray-700">
                                    {section.content}
                                </div>
                            </div>
                        </div>
                    </section>
                );
            })}
        </div>
    );
}
