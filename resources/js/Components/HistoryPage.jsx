import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import Button from '@/Components/Button';
import Card from '@/Components/Card';
import DataTable from '@/Components/DataTable';
import EmptyState from '@/Components/EmptyState';
import Modal from '@/Components/Modal';
import Pagination from '@/Components/Pagination';
import StatCard from '@/Components/StatCard';
import { StatCardSkeleton } from '@/Components/Skeleton';
import { formatDateTime } from '@/Utils/date';

export default function HistoryPage({
    title,
    description,
    actionLabel,
    actionIcon: ActionIcon,
    onCreate,
    stats = [],
    filters = {},
    records,
    columns,
    detailFields,
    actions,
    filterOptions = {},
    filterUrl,
    children,
}) {
    const { appTimezone } = usePage().props;
    const [search, setSearch] = useState(filters.search ?? '');
    const [dateFrom, setDateFrom] = useState(filters.date_from ?? '');
    const [dateTo, setDateTo] = useState(filters.date_to ?? '');
    const [locationId, setLocationId] = useState(filters.location_id ?? '');
    const [entityId, setEntityId] = useState(filters.item_id ?? filters.asset_id ?? '');
    const [selected, setSelected] = useState(null);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        setSearch(filters.search ?? '');
        setDateFrom(filters.date_from ?? '');
        setDateTo(filters.date_to ?? '');
        setLocationId(filters.location_id ?? '');
        setEntityId(filters.item_id ?? filters.asset_id ?? '');
    }, [filters.search, filters.date_from, filters.date_to, filters.location_id, filters.item_id, filters.asset_id]);

    function applyFilters(event) {
        if (event) event.preventDefault();
        router.get(filterUrl, {
            search: search || undefined,
            date_from: dateFrom || undefined,
            date_to: dateTo || undefined,
            location_id: locationId || undefined,
            [filterOptions.entityKey ?? 'item_id']: entityId || undefined,
        }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    function resetFilters() {
        setSearch('');
        setDateFrom('');
        setDateTo('');
        setLocationId('');
        setEntityId('');
        router.get(filterUrl, {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    const rows = records?.data ?? [];

    return (
        <AuthenticatedLayout>
            <Head title={title} />
            <PageHeader title={title} description={description}>
                <Button onClick={onCreate}>
                    {ActionIcon && <ActionIcon className="h-4 w-4" />}
                    {actionLabel}
                </Button>
            </PageHeader>

            <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {loading
                    ? Array.from({ length: stats.length || 4 }).map((_, index) => <StatCardSkeleton key={index} />)
                    : stats.map((stat) => <StatCard key={stat.label} {...stat} />)}
            </div>

            <Card className="mb-4">
                <form onSubmit={applyFilters} className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                    <div className="relative lg:col-span-2">
                        <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                        <input
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Cari riwayat..."
                            aria-label="Cari riwayat"
                            className="h-11 w-full rounded-btn border border-line bg-white pl-10 pr-3.5 text-sm focus:border-primary focus:outline-none"
                        />
                    </div>
                    <input type="date" value={dateFrom} onChange={(event) => setDateFrom(event.target.value)} aria-label="Tanggal dari" className="h-11 rounded-btn border border-line bg-white px-3.5 text-sm focus:border-primary focus:outline-none" />
                    <input type="date" value={dateTo} onChange={(event) => setDateTo(event.target.value)} aria-label="Tanggal sampai" className="h-11 rounded-btn border border-line bg-white px-3.5 text-sm focus:border-primary focus:outline-none" />
                    <select value={locationId} onChange={(event) => setLocationId(event.target.value)} aria-label="Filter lokasi" className="h-11 rounded-btn border border-line bg-white px-3.5 text-sm focus:border-primary focus:outline-none">
                        <option value="">Semua Lokasi</option>
                        {(filterOptions.locations ?? []).map((location) => <option key={location.id} value={location.id}>{location.nama}</option>)}
                    </select>
                    {filterOptions.entities && (
                        <select value={entityId} onChange={(event) => setEntityId(event.target.value)} aria-label={filterOptions.entityLabel ?? 'Filter barang atau aset'} className="h-11 rounded-btn border border-line bg-white px-3.5 text-sm focus:border-primary focus:outline-none">
                            <option value="">Semua {filterOptions.entityLabel ?? 'Barang'}</option>
                            {filterOptions.entities.map((entity) => <option key={entity.id} value={entity.id}>{entity.nama} ({entity.kode})</option>)}
                        </select>
                    )}
                    <div className="flex gap-2 sm:col-span-2 lg:col-span-6">
                        <Button type="submit" className="flex-1 sm:flex-none">Terapkan Filter</Button>
                        <Button type="button" variant="secondary" onClick={resetFilters}>Reset</Button>
                    </div>
                </form>
            </Card>

            {children}

            {loading ? (
                <DataTable columns={columns} rows={rows} loading />
            ) : rows.length === 0 ? (
                <EmptyState title={`Belum Ada ${title}`} description={`Belum ada data ${title.toLowerCase()} yang sesuai dengan filter.`} />
            ) : (
                <>
                    <DataTable columns={columns} rows={rows} actions={actions ? (row) => actions(row, () => setSelected(row)) : undefined} />
                    <Pagination links={records?.links} />
                </>
            )}

            <Modal open={!!selected} onClose={() => setSelected(null)} title={`Detail ${title}`} size="lg">
                {selected && (
                    <>
                        <dl className="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                            {detailFields(selected).map((field) => (
                                <div key={field.label}>
                                    <dt className="text-xs font-medium uppercase tracking-wide text-muted">{field.label}</dt>
                                    <dd className="mt-1 break-words text-sm font-medium text-ink">{field.value || '-'}</dd>
                                </div>
                            ))}
                        </dl>
                        <div className="mt-5 border-t border-line pt-4 text-xs text-muted">
                            <p>Dicatat oleh: {selected.recorder?.name ?? selected.recorder?.nama ?? selected.user?.name ?? '-'}</p>
                            <p className="mt-1">Dibuat: {formatDateTime(selected.created_at, appTimezone)}</p>
                            <p className="mt-1">Diubah: {formatDateTime(selected.updated_at, appTimezone)}</p>
                        </div>
                    </>
                )}
            </Modal>
        </AuthenticatedLayout>
    );
}
