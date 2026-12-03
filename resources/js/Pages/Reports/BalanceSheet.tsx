import ErpLayout from '@/Layouts/ErpLayout';
import { Head } from '@inertiajs/react';
import { Landmark, Wallet } from 'lucide-react';
import SummaryCard from '@/Components/SummaryCard';

interface BsData { total_assets?: number; total_liabilities?: number; }

export default function BalanceSheet({ data = {} }: { data?: BsData }) {
    return (
        <ErpLayout>
            <Head title="Bilan Comptable" />
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <SummaryCard label="Actif" value={`${(data.total_assets || 0).toLocaleString()} FCFA`} icon={Landmark} />
                <SummaryCard label="Passif" value={`${(data.total_liabilities || 0).toLocaleString()} FCFA`} icon={Wallet} />
            </div>
        </ErpLayout>
    );
}
