import { useMemo, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowLeftRight, CalendarDays, Eye, MapPin, Pencil, Plus, ShieldCheck, Trash2 } from 'lucide-react';
import Button from '@/Components/Button';
import ConfirmModal from '@/Components/ConfirmModal';
import FormInput from '@/Components/FormInput';
import FormSelect from '@/Components/FormSelect';
import FormTextarea from '@/Components/FormTextarea';
import HistoryPage from '@/Components/HistoryPage';
import Modal from '@/Components/Modal';
import { KondisiBadge } from '@/Components/StatusBadge';
import { dateInputValue, formatDate, todayInTimezone } from '@/Utils/date';

const value = (input) => input ?? 0;

export default function AssetMutationIndex({ mutations, assets = [], locations = [], filters = {}, stats = {} }) {
    const { auth, appTimezone } = usePage().props;
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [deleting, setDeleting] = useState(null);
    const isAdmin = auth.user?.roles?.some((role) => role.name?.toLowerCase().includes('admin'));
    const form = useForm({ asset_id: '', to_location_id: '', tanggal: todayInTimezone(appTimezone), pj_baru: '', keterangan: '' });
    const asset = useMemo(() => assets.find((entry) => String(entry.id) === String(form.data.asset_id)), [assets, form.data.asset_id]);
    const targetLocation = locations.find((location) => String(location.id) === String(form.data.to_location_id));
    const sameLocation = asset && String(asset.location_id) === String(form.data.to_location_id);

    function openCreate() {
        setEditing(null);
        form.reset();
        form.setData('tanggal', todayInTimezone(appTimezone));
        setFormOpen(true);
    }

    function openEdit(mutation) {
        setEditing(mutation);
        form.setData({
            asset_id: mutation.asset_id ?? mutation.asset?.id ?? '',
            to_location_id: mutation.to_location_id ?? mutation.to_location?.id ?? '',
            tanggal: dateInputValue(mutation.tanggal),
            pj_baru: mutation.pj_baru ?? '',
            keterangan: mutation.keterangan ?? '',
        });
        setFormOpen(true);
    }

    function submit(event) {
        event.preventDefault();
        const options = { onSuccess: () => setFormOpen(false), preserveScroll: true };
        if (editing) form.put(route('aset.mutasi.update', editing.id), options);
        else form.post(route('aset.mutasi.store', form.data.asset_id), options);
    }

    function confirmDelete() {
        if (!deleting) return;
        router.delete(route('aset.mutasi.destroy', deleting.id), {
            onSuccess: () => setDeleting(null),
            preserveScroll: true,
        });
    }

    const columns = [
        { key: 'tanggal', label: 'Tanggal', render: (row) => formatDate(row.tanggal) },
        { key: 'asset', label: 'Aset', render: (row) => (
            <div>
                <p className="font-medium text-ink">{row.asset?.nama ?? '-'}</p>
                <p className="text-xs text-muted">{row.asset?.kode ?? ''}</p>
                {row.asset?.kondisi && <KondisiBadge kondisi={row.asset.kondisi} />}
            </div>
        ) },
        { key: 'locations', label: 'Lokasi Asal → Tujuan', render: (row) => `${row.from_location?.nama ?? '-'} → ${row.to_location?.nama ?? '-'}` },
        { key: 'pj_baru', label: 'PJ Baru' },
        { key: 'recorder', label: 'Dicatat Oleh', render: (row) => row.recorder?.name ?? row.user?.name ?? '-' },
    ];
    const detailFields = (row) => [
        { label: 'Tanggal', value: formatDate(row.tanggal) },
        { label: 'Aset', value: row.asset?.nama },
        { label: 'Kode Aset', value: row.asset?.kode },
        { label: 'Lokasi Asal', value: row.from_location?.nama },
        { label: 'Lokasi Tujuan', value: row.to_location?.nama },
        { label: 'PJ Sebelumnya', value: row.previous_responsible_party ?? row.pj_lama ?? row.pj_sebelumnya },
        { label: 'PJ Baru', value: row.pj_baru },
        { label: 'Keterangan', value: row.keterangan },
    ];

    return (
        <>
            <HistoryPage
                title="Mutasi Aset"
                description="Riwayat perpindahan lokasi aset."
                actionLabel="Mutasi Aset"
                actionIcon={Plus}
                onCreate={openCreate}
                filterUrl={route('aset.mutasi.index')}
                filters={filters}
                filterOptions={{ locations, entities: assets, entityLabel: 'Aset', entityKey: 'asset_id' }}
                records={mutations}
                stats={[
                    { label: 'Total Mutasi', value: value(stats.total_mutations ?? stats.total_transactions), icon: ArrowLeftRight, tone: 'blue' },
                    { label: 'Mutasi Bulan Ini', value: value(stats.this_month), icon: CalendarDays, tone: 'navy' },
                    { label: 'Aset Dipindah (Unik)', value: value(stats.unique_assets ?? stats.assets_moved), icon: ShieldCheck, tone: 'green' },
                    { label: 'Lokasi Tujuan Terbanyak', value: stats.top_destination ?? stats.top_location ?? '-', icon: MapPin, tone: 'yellow' },
                ]}
                columns={columns}
                detailFields={detailFields}
                actions={(row, showDetails) => (
                    <>
                        <button type="button" onClick={showDetails} title="Lihat detail" aria-label="Lihat detail" className="rounded-btn p-2 text-muted hover:bg-primary-soft hover:text-primary"><Eye className="h-4 w-4" /></button>
                        {isAdmin && <button type="button" onClick={() => openEdit(row)} title="Edit" aria-label="Edit" className="rounded-btn p-2 text-muted hover:bg-primary-soft hover:text-primary"><Pencil className="h-4 w-4" /></button>}
                        {isAdmin && <button type="button" onClick={() => setDeleting(row)} title="Hapus" aria-label="Hapus" className="rounded-btn p-2 text-muted hover:bg-danger-soft hover:text-danger"><Trash2 className="h-4 w-4" /></button>}
                    </>
                )}
            />

            <Modal open={formOpen} onClose={() => setFormOpen(false)} title={editing ? 'Edit Mutasi Aset' : 'Tambah Mutasi Aset'} size="lg">
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <FormInput label="Tanggal" type="date" value={form.data.tanggal} onChange={(event) => form.setData('tanggal', event.target.value)} error={form.errors.tanggal} />
                        <FormInput label="Kode Aset" value={asset?.kode ?? '-'} disabled hint="Kode aset mengikuti data aset." />
                    </div>
                    <FormSelect label="Aset" value={form.data.asset_id} onChange={(event) => form.setData('asset_id', event.target.value)} error={form.errors.asset_id} placeholder="Pilih aset" disabled={!!editing}>
                        {assets.map((entry) => <option key={entry.id} value={entry.id}>{entry.nama} ({entry.kode})</option>)}
                    </FormSelect>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <FormInput label="Lokasi Asal" value={editing?.from_location?.nama ?? asset?.location?.nama ?? '-'} readOnly />
                        <FormSelect label="Lokasi Tujuan" value={form.data.to_location_id} onChange={(event) => form.setData('to_location_id', event.target.value)} error={form.errors.to_location_id} placeholder="Pilih lokasi tujuan">
                            {locations.map((location) => <option key={location.id} value={location.id}>{location.nama}</option>)}
                        </FormSelect>
                    </div>
                    {sameLocation && <p className="text-sm font-medium text-danger">Lokasi tujuan harus berbeda dari lokasi asal.</p>}
                    {asset && targetLocation && (
                        <div className="grid grid-cols-1 items-center gap-3 rounded-card bg-surface p-4 sm:grid-cols-[1fr_auto_1fr]">
                            <div><p className="text-xs text-muted">Lokasi Asal</p><p className="font-semibold text-ink">{editing?.from_location?.nama ?? asset.location?.nama ?? '-'}</p></div>
                            <ArrowDown className="mx-auto h-5 w-5 text-primary" />
                            <div><p className="text-xs text-muted">Lokasi Tujuan</p><p className="font-semibold text-success">{targetLocation.nama}</p></div>
                        </div>
                    )}
                    <FormInput label="Penanggung Jawab Baru" value={form.data.pj_baru} onChange={(event) => form.setData('pj_baru', event.target.value)} error={form.errors.pj_baru} placeholder="Opsional" />
                    <FormTextarea label="Keterangan" value={form.data.keterangan} onChange={(event) => form.setData('keterangan', event.target.value)} error={form.errors.keterangan} placeholder="Keterangan pemindahan (opsional)" />
                    <div className="flex flex-col gap-3 pt-2 sm:flex-row sm:justify-end">
                        <Button type="button" variant="secondary" onClick={() => setFormOpen(false)}>Batal</Button>
                        <Button type="submit" disabled={form.processing || !asset || Boolean(sameLocation)}>{form.processing ? 'Memproses...' : editing ? 'Simpan Perubahan' : 'Proses Mutasi'}</Button>
                    </div>
                </form>
            </Modal>
            <ConfirmModal open={!!deleting} onClose={() => setDeleting(null)} onConfirm={confirmDelete} title="Hapus Mutasi Aset" message={`Mutasi aset "${deleting?.asset?.nama ?? ''}" akan dihapus dan lokasi serta PJ dikembalikan.`} />
        </>
    );
}
