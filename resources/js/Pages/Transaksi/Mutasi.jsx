import { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowDown, ArrowLeftRight, Boxes, CalendarDays, Eye, MapPin, Pencil, Plus, Trash2 } from 'lucide-react';
import Button from '@/Components/Button';
import ConfirmModal from '@/Components/ConfirmModal';
import FormInput from '@/Components/FormInput';
import FormSelect from '@/Components/FormSelect';
import FormTextarea from '@/Components/FormTextarea';
import HistoryPage from '@/Components/HistoryPage';
import Modal from '@/Components/Modal';
import { dateInputValue, formatDate, todayInTimezone } from '@/Utils/date';

const value = (input) => input ?? 0;

export default function Mutasi({ nomor, items = [], locations = [], transactions, records, filters = {}, stats = {} }) {
    const { auth, appTimezone } = usePage().props;
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [deleting, setDeleting] = useState(null);
    const history = records ?? transactions;
    const isAdmin = auth.user?.roles?.some((role) => role.name?.toLowerCase().includes('admin'));
    const form = useForm({
        tanggal: todayInTimezone(appTimezone),
        item_id: '',
        location_from_id: '',
        location_to_id: '',
        jumlah: '',
        keterangan: '',
    });

    const item = items.find((entry) => String(entry.id) === String(form.data.item_id));
    const fromLocation = locations.find((location) => String(location.id) === String(form.data.location_from_id));
    const toLocation = locations.find((location) => String(location.id) === String(form.data.location_to_id));
    const stockAt = (locationId) => {
        if (!item || !locationId) return null;
        const stock = item.stocks?.find((entry) => String(entry.location_id) === String(locationId));
        return stock ? Number(stock.jumlah) : 0;
    };
    const fromStock = stockAt(form.data.location_from_id);
    const toStock = stockAt(form.data.location_to_id);
    const quantity = Number(form.data.jumlah) || 0;
    const overStock = fromStock !== null && quantity > fromStock;
    const sameLocation = form.data.location_from_id && form.data.location_to_id && String(form.data.location_from_id) === String(form.data.location_to_id);

    function openCreate() {
        setEditing(null);
        form.reset();
        form.setData('tanggal', todayInTimezone(appTimezone));
        setFormOpen(true);
    }

    function openEdit(transaction) {
        setEditing(transaction);
        form.setData({
            tanggal: dateInputValue(transaction.tanggal),
            item_id: transaction.item_id ?? transaction.item?.id ?? '',
            location_from_id: transaction.location_from_id ?? transaction.location_from?.id ?? '',
            location_to_id: transaction.location_to_id ?? transaction.location_to?.id ?? '',
            jumlah: transaction.jumlah,
            keterangan: transaction.keterangan ?? '',
        });
        setFormOpen(true);
    }

    function submit(event) {
        event.preventDefault();
        const options = { onSuccess: () => setFormOpen(false), preserveScroll: true };
        if (editing) form.put(route('mutasi.update', editing.id), options);
        else form.post(route('mutasi.store'), options);
    }

    function confirmDelete() {
        if (!deleting) return;
        router.delete(route('mutasi.destroy', deleting.id), {
            onSuccess: () => setDeleting(null),
            preserveScroll: true,
        });
    }

    const columns = [
        { key: 'tanggal', label: 'Tanggal', render: (row) => formatDate(row.tanggal) },
        { key: 'nomor', label: 'No. Transaksi', render: (row) => row.nomor ?? row.nomor_transaksi ?? '-' },
        { key: 'item', label: 'Barang', render: (row) => row.item?.nama ?? row.item_nama ?? '-' },
        { key: 'jumlah', label: 'Jumlah', render: (row) => `${row.jumlah} ${row.item?.satuan ?? ''}` },
        { key: 'locations', label: 'Lokasi Asal → Tujuan', render: (row) => `${row.from_location?.nama ?? row.location_from?.nama ?? '-'} → ${row.to_location?.nama ?? row.location_to?.nama ?? '-'}` },
        { key: 'recorder', label: 'Dicatat Oleh', render: (row) => row.recorder?.name ?? row.user?.name ?? '-' },
    ];
    const detailFields = (row) => [
        { label: 'Tanggal', value: formatDate(row.tanggal) },
        { label: 'Nomor Transaksi', value: row.nomor ?? row.nomor_transaksi },
        { label: 'Barang', value: row.item?.nama ?? row.item_nama },
        { label: 'Jumlah', value: `${row.jumlah} ${row.item?.satuan ?? ''}` },
        { label: 'Lokasi Asal', value: row.from_location?.nama ?? row.location_from?.nama },
        { label: 'Lokasi Tujuan', value: row.to_location?.nama ?? row.location_to?.nama },
        { label: 'Keterangan', value: row.keterangan },
    ];

    return (
        <>
            <HistoryPage
                title="Mutasi Barang"
                description="Riwayat perpindahan stok antar lokasi."
                actionLabel="Mutasi Barang"
                actionIcon={Plus}
                onCreate={openCreate}
                filterUrl={route('mutasi.index')}
                filters={filters}
                filterOptions={{ locations, entities: items, entityLabel: 'Barang', entityKey: 'item_id' }}
                records={history}
                stats={[
                    { label: 'Total Mutasi', value: value(stats.total_mutations ?? stats.total_transactions), icon: ArrowLeftRight, tone: 'blue' },
                    { label: 'Total Unit Dipindah', value: value(stats.total_units), icon: Boxes, tone: 'green' },
                    { label: 'Mutasi Bulan Ini', value: value(stats.this_month), icon: CalendarDays, tone: 'navy' },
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

            <Modal open={formOpen} onClose={() => setFormOpen(false)} title={editing ? 'Edit Mutasi Barang' : 'Tambah Mutasi Barang'} size="xl">
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <FormInput label="Tanggal" type="date" value={form.data.tanggal} onChange={(event) => form.setData('tanggal', event.target.value)} error={form.errors.tanggal} />
                        <FormInput label="Nomor Transaksi" value={editing?.nomor ?? editing?.nomor_transaksi ?? nomor ?? ''} disabled hint="Nomor transaksi tidak dapat diubah." />
                    </div>
                    <FormSelect label="Barang" value={form.data.item_id} onChange={(event) => form.setData('item_id', event.target.value)} error={form.errors.item_id} placeholder="Pilih barang">
                        {items.map((entry) => <option key={entry.id} value={entry.id}>{entry.nama} ({entry.kode})</option>)}
                    </FormSelect>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <FormSelect label="Lokasi Asal" value={form.data.location_from_id} onChange={(event) => form.setData('location_from_id', event.target.value)} error={form.errors.location_from_id} placeholder="Pilih lokasi asal">
                            {locations.map((location) => <option key={location.id} value={location.id}>{location.nama}</option>)}
                        </FormSelect>
                        <FormSelect label="Lokasi Tujuan" value={form.data.location_to_id} onChange={(event) => form.setData('location_to_id', event.target.value)} error={form.errors.location_to_id} placeholder="Pilih lokasi tujuan">
                            {locations.map((location) => <option key={location.id} value={location.id}>{location.nama}</option>)}
                        </FormSelect>
                    </div>
                    <FormInput label="Jumlah" type="number" min="1" value={form.data.jumlah} onChange={(event) => form.setData('jumlah', event.target.value)} error={form.errors.jumlah} />
                    {sameLocation && <p className="flex items-center gap-2 text-sm font-medium text-danger"><AlertTriangle className="h-4 w-4" />Lokasi asal dan tujuan tidak boleh sama.</p>}
                    {overStock && <p className="flex items-center gap-2 text-sm font-medium text-danger"><AlertTriangle className="h-4 w-4" />Stok tidak mencukupi.</p>}
                    {item && fromLocation && toLocation && (
                        <div className="grid grid-cols-1 items-center gap-3 rounded-card bg-surface p-4 sm:grid-cols-[1fr_auto_1fr]">
                            <div>
                                <p className="text-xs font-medium text-muted">Lokasi Asal · Stok: {fromStock}</p>
                                <p className="font-semibold text-ink">{fromLocation.nama}</p>
                                <p className="text-xs text-muted">Sesudah: {Math.max(0, fromStock - quantity)} {item.satuan}</p>
                            </div>
                            <ArrowDown className="mx-auto h-5 w-5 text-primary" />
                            <div>
                                <p className="text-xs font-medium text-muted">Lokasi Tujuan · Stok: {toStock}</p>
                                <p className="font-semibold text-ink">{toLocation.nama}</p>
                                <p className="text-xs text-muted">Sesudah: {toStock + quantity} {item.satuan}</p>
                            </div>
                        </div>
                    )}
                    <FormTextarea label="Keterangan" value={form.data.keterangan} onChange={(event) => form.setData('keterangan', event.target.value)} error={form.errors.keterangan} placeholder="Keterangan pemindahan (opsional)" />
                    <div className="flex flex-col gap-3 pt-2 sm:flex-row sm:justify-end">
                        <Button type="button" variant="secondary" onClick={() => setFormOpen(false)}>Batal</Button>
                        <Button type="submit" disabled={form.processing || Boolean(overStock || sameLocation)}>{form.processing ? 'Memproses...' : editing ? 'Simpan Perubahan' : 'Proses Mutasi'}</Button>
                    </div>
                </form>
            </Modal>
            <ConfirmModal open={!!deleting} onClose={() => setDeleting(null)} onConfirm={confirmDelete} title="Hapus Mutasi Barang" message={`Mutasi "${deleting?.nomor ?? deleting?.nomor_transaksi ?? ''}" akan dihapus dan stok dikembalikan ke lokasi asal.`} />
        </>
    );
}
