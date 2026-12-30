import ErpLayout from '@/Layouts/ErpLayout';
import { Head } from '@inertiajs/react';
import { TrendingDown, TrendingUp } from 'lucide-react';
import SummaryCard from '@/Components/SummaryCard';
import { useMoneyFormatter } from '@/lib/formatMoney';

interface PnlData { total_expenses?: number; total_revenues?: number; net_income?: number; }

export default function ProfitAndLoss({ data = {} }: { data?: PnlData }) {
    const { formatMoney } = useMoneyFormatter();
    return (
        <ErpLayout>
            <Head title="Compte de Résultat" />
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                <SummaryCard label="Charges" value={formatMoney(data.total_expenses)} icon={TrendingDown} valueClassName="text-rose-700 dark:text-rose-400" />
                <SummaryCard label="Produits" value={formatMoney(data.total_revenues)} icon={TrendingUp} valueClassName="text-emerald-700 dark:text-emerald-400" />
            </div>
            <div className="rounded-xl border border-gray-200 bg-white p-6 text-center shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <p className="text-sm text-gray-500 mb-1 uppercase tracking-wide">Résultat Net</p>
                <p className={'text-4xl font-bold ' + ((data.net_income || 0) >= 0 ? 'text-green-700' : 'text-red-700')}>
                    {formatMoney(data.net_income)}
                </p>
                <p className="text-sm text-gray-500 mt-2">{(data.net_income || 0) >= 0 ? 'Bénéfice' : 'Perte'}</p>
            </div>
        </ErpLayout>
    );
}
