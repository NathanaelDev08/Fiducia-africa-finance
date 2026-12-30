import ErpLayout from '@/Layouts/ErpLayout';
import { Head } from '@inertiajs/react';
import { Landmark, Wallet } from 'lucide-react';
import SummaryCard from '@/Components/SummaryCard';
import { useMoneyFormatter } from '@/lib/formatMoney';

interface BsData { total_assets?: number; total_liabilities?: number; }

export default function BalanceSheet({ data = {} }: { data?: BsData }) {
    const { formatMoney } = useMoneyFormatter();
    return (
        <ErpLayout>
            <Head title="Bilan Comptable" />
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <SummaryCard label="Actif" value={formatMoney(data.total_assets)} icon={Landmark} />
                <SummaryCard label="Passif" value={formatMoney(data.total_liabilities)} icon={Wallet} />
            </div>
        </ErpLayout>
    );
}
