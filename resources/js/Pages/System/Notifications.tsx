import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, router } from '@inertiajs/react';
import axios from 'axios';
import {
  AlertTriangle,
  ArrowRight,
  Bell,
  Check,
  CheckCheck,
  FileText,
  Landmark,
  Package,
  RefreshCw,
  Search,
  ShoppingBag,
  Users,
  Wallet,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

interface AlertItem {
  key?: string;
  type: string;
  severity: 'high' | 'medium' | 'low' | string;
  message: string;
  link: string;
  notification_id?: string | null;
  is_read?: boolean;
  read_at?: string | null;
  created_at?: string | null;
}

const SEV: Record<string, { label: string; badge: string; border: string }> = {
  high: {
    label: 'Urgent',
    badge: 'bg-rose-100 text-rose-800 border border-rose-200',
    border: 'border-l-4 border-l-rose-500',
  },
  medium: {
    label: 'À suivre',
    badge: 'bg-amber-100 text-amber-800 border border-amber-200',
    border: 'border-l-4 border-l-amber-400',
  },
  low: {
    label: 'Info',
    badge: 'bg-sky-100 text-sky-800 border border-sky-200',
    border: 'border-l-4 border-l-sky-400',
  },
};

const TYPE_META: Record<string, { label: string; icon: typeof Bell }> = {
  tax: { label: 'Fiscalité', icon: Landmark },
  social: { label: 'Social / CNPS', icon: Users },
  customer: { label: 'Clients', icon: Wallet },
  supplier: { label: 'Fournisseurs', icon: ShoppingBag },
  document: { label: 'Documents RH', icon: FileText },
  contract: { label: 'Contrats RH', icon: Users },
  inventory: { label: 'Stocks', icon: Package },
};

type FilterKey = 'all' | 'unread' | 'high' | 'medium' | 'low';

export default function Notifications({
  alerts: initialAlerts,
  high_count,
}: {
  alerts: AlertItem[];
  high_count: number;
  unread_count?: number;
}) {
  const [alerts, setAlerts] = useState<AlertItem[]>(initialAlerts);
  const [isRefreshing, setIsRefreshing] = useState(false);
  const [markingAll, setMarkingAll] = useState(false);
  const [markingId, setMarkingId] = useState<string | null>(null);
  const [filter, setFilter] = useState<FilterKey>('all');
  const [typeFilter, setTypeFilter] = useState<string>('all');
  const [search, setSearch] = useState('');

  useEffect(() => {
    setAlerts(initialAlerts);
  }, [initialAlerts]);

  useEffect(() => {
    const intervalId = window.setInterval(() => {
      router.reload({
        only: ['alerts', 'high_count', 'unread_count'],
        onStart: () => setIsRefreshing(true),
        onFinish: () => setIsRefreshing(false),
      });
    }, 30_000);
    return () => window.clearInterval(intervalId);
  }, []);

  const refreshNow = () => {
    setIsRefreshing(true);
    router.reload({
      only: ['alerts', 'high_count', 'unread_count'],
      onFinish: () => setIsRefreshing(false),
    });
  };

  const markAllRead = async () => {
    if (markingAll) return;
    setMarkingAll(true);
    try {
      await axios.post(route('notifications.read-all'));
      setAlerts((prev) => prev.map((a) => ({ ...a, is_read: true })));
      router.reload({ only: ['alerts', 'high_count', 'unread_count'] });
    } finally {
      setMarkingAll(false);
    }
  };

  const markOneRead = async (notificationId: string) => {
    if (markingId) return;
    setMarkingId(notificationId);
    try {
      await axios.post(route('notifications.read', notificationId));
      setAlerts((prev) =>
        prev.map((a) => (a.notification_id === notificationId ? { ...a, is_read: true } : a)),
      );
    } finally {
      setMarkingId(null);
    }
  };

  const counts = useMemo(() => {
    const unread = alerts.filter((a) => !a.is_read).length;
    const medium = alerts.filter((a) => a.severity === 'medium').length;
    const low = alerts.filter((a) => a.severity === 'low').length;
    return { total: alerts.length, high: high_count, medium, low, unread };
  }, [alerts, high_count]);

  const availableTypes = useMemo(() => {
    const unique = Array.from(new Set(alerts.map((a) => a.type)));
    return unique;
  }, [alerts]);

  const filteredAlerts = useMemo(() => {
    const q = search.trim().toLowerCase();
    return alerts.filter((a) => {
      if (filter === 'unread' && a.is_read) return false;
      if ((filter === 'high' || filter === 'medium' || filter === 'low') && a.severity !== filter) {
        return false;
      }
      if (typeFilter !== 'all' && a.type !== typeFilter) return false;
      if (q) {
        const typeLabel = TYPE_META[a.type]?.label.toLowerCase() ?? '';
        if (!a.message.toLowerCase().includes(q) && !typeLabel.includes(q)) return false;
      }
      return true;
    });
  }, [alerts, filter, typeFilter, search]);

  return (
    <ErpLayout>
      <Head title="Notifications & alertes" />
      <div className="py-6">
        <div className="mx-auto max-w-5xl space-y-5 px-4 sm:px-6 lg:px-8">
          {/* En-tête */}
          <div className="flex flex-wrap items-center justify-between gap-4">
            <div>
              <h1 className="flex items-center gap-2 text-2xl font-bold text-gray-900">
                <Bell className="h-6 w-6 text-indigo-700" />
                Notifications &amp; alertes
              </h1>
              <p className="mt-1 text-sm text-gray-500">
                {counts.high > 0 ? `${counts.high} alerte(s) urgente(s)` : 'Aucune alerte urgente'} ·{' '}
                {counts.unread} non lue(s) · {isRefreshing ? 'Actualisation...' : 'Actualisation auto 30 s'}
              </p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <button
                type="button"
                onClick={refreshNow}
                disabled={isRefreshing}
                className="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-60"
              >
                <RefreshCw className={`h-3.5 w-3.5 ${isRefreshing ? 'animate-spin' : ''}`} />
                Actualiser
              </button>
              <button
                type="button"
                onClick={markAllRead}
                disabled={markingAll || counts.unread === 0}
                className="inline-flex items-center gap-1.5 rounded-lg bg-indigo-900 px-3.5 py-2 text-xs font-semibold text-white hover:bg-indigo-800 disabled:cursor-not-allowed disabled:opacity-50"
              >
                <CheckCheck className="h-3.5 w-3.5" />
                {markingAll ? 'Traitement...' : 'Tout marquer comme lu'}
              </button>
            </div>
          </div>

          {/* Cartes résumé */}
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div className="rounded-xl border border-gray-200 bg-white p-3.5 shadow-sm">
              <p className="text-xs text-gray-500">Total alertes</p>
              <p className="mt-1 text-xl font-bold text-gray-900">{counts.total}</p>
            </div>
            <div className="rounded-xl border border-rose-200 bg-rose-50/50 p-3.5 shadow-sm">
              <p className="text-xs font-medium text-rose-700">Urgentes</p>
              <p className="mt-1 text-xl font-bold text-rose-800">{counts.high}</p>
            </div>
            <div className="rounded-xl border border-amber-200 bg-amber-50/50 p-3.5 shadow-sm">
              <p className="text-xs font-medium text-amber-700">À suivre</p>
              <p className="mt-1 text-xl font-bold text-amber-800">{counts.medium}</p>
            </div>
            <div className="rounded-xl border border-indigo-200 bg-indigo-50/50 p-3.5 shadow-sm">
              <p className="text-xs font-medium text-indigo-700">Non lues</p>
              <p className="mt-1 text-xl font-bold text-indigo-900">{counts.unread}</p>
            </div>
          </div>

          {/* Filtres & recherche */}
          <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white p-3.5 shadow-sm">
            <div className="flex flex-wrap items-center gap-1.5">
              {(
                [
                  ['all', `Toutes (${counts.total})`],
                  ['unread', `Non lues (${counts.unread})`],
                  ['high', `Urgentes (${counts.high})`],
                  ['medium', `À suivre (${counts.medium})`],
                  ['low', `Info (${counts.low})`],
                ] as Array<[FilterKey, string]>
              ).map(([key, label]) => (
                <button
                  key={key}
                  type="button"
                  onClick={() => setFilter(key)}
                  className={`rounded-lg px-2.5 py-1.5 text-xs font-semibold transition ${
                    filter === key
                      ? 'bg-indigo-900 text-white'
                      : 'bg-gray-100 text-gray-700 hover:bg-gray-200'
                  }`}
                >
                  {label}
                </button>
              ))}
            </div>

            <div className="flex flex-wrap items-center gap-2">
              {availableTypes.length > 1 && (
                <select
                  value={typeFilter}
                  onChange={(e) => setTypeFilter(e.target.value)}
                  className="rounded-lg border-gray-300 text-xs"
                  aria-label="Filtrer par domaine"
                >
                  <option value="all">Tous les domaines</option>
                  {availableTypes.map((t) => (
                    <option key={t} value={t}>
                      {TYPE_META[t]?.label ?? t}
                    </option>
                  ))}
                </select>
              )}
              <div className="relative">
                <Search className="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-gray-400" />
                <input
                  type="search"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Filtrer les alertes..."
                  className="w-48 rounded-lg border-gray-300 pl-8 text-xs"
                />
              </div>
            </div>
          </div>

          {/* Liste des notifications */}
          <div className="space-y-2.5">
            {filteredAlerts.length === 0 ? (
              <div className="rounded-xl border border-gray-200 bg-white p-10 text-center shadow-sm">
                <CheckCheck className="mx-auto h-8 w-8 text-emerald-500" />
                <p className="mt-2 font-medium text-gray-800">
                  {alerts.length === 0
                    ? 'Aucune alerte active. Tout est à jour !'
                    : 'Aucune notification ne correspond à ces filtres.'}
                </p>
              </div>
            ) : (
              filteredAlerts.map((a, i) => {
                const sev = SEV[a.severity] || SEV.low;
                const typeMeta = TYPE_META[a.type] || { label: a.type, icon: AlertTriangle };
                const Icon = typeMeta.icon;
                const isRead = Boolean(a.is_read);

                return (
                  <div
                    key={a.key ?? i}
                    className={`flex flex-wrap items-center justify-between gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm transition hover:shadow-md ${sev.border} ${
                      isRead ? 'opacity-75' : ''
                    }`}
                  >
                    <div className="flex min-w-0 flex-1 items-start gap-3.5">
                      <span className="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-700">
                        <Icon className="h-4 w-4" />
                      </span>
                      <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                          {!isRead && (
                            <span
                              title="Non lue"
                              className="h-2 w-2 rounded-full bg-indigo-600"
                            />
                          )}
                          <span className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${sev.badge}`}>
                            {sev.label}
                          </span>
                          <span className="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">
                            {typeMeta.label}
                          </span>
                        </div>
                        <p className={`mt-1.5 text-sm ${isRead ? 'text-gray-600' : 'font-medium text-gray-900'}`}>
                          {a.message}
                        </p>
                      </div>
                    </div>

                    <div className="flex shrink-0 items-center gap-2">
                      {!isRead && a.notification_id && (
                        <button
                          type="button"
                          onClick={() => markOneRead(a.notification_id!)}
                          disabled={markingId === a.notification_id}
                          className="inline-flex items-center gap-1 rounded-lg border border-gray-200 bg-gray-50 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-100 disabled:opacity-50"
                        >
                          <Check className="h-3.5 w-3.5" />
                          Marquer lu
                        </button>
                      )}
                      <Link
                        href={a.link}
                        className="inline-flex items-center gap-1 rounded-lg bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                      >
                        Traiter
                        <ArrowRight className="h-3.5 w-3.5" />
                      </Link>
                    </div>
                  </div>
                );
              })
            )}
          </div>
        </div>
      </div>
    </ErpLayout>
  );
}
