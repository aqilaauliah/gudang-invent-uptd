import { useMemo, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, Boxes, CalendarCheck, CalendarDays, Eye, PackageMinus, Pencil, Plus, Trash2 } from 'lucide-react';
import Button from '@/Components/Button';
import ConfirmModal from '@/Components/ConfirmModal';
import FormInput from '@/Components/FormInput';
import FormSelect from '@/Components/FormSelect';
import FormTextarea from '@/Components/FormTextarea';
import HistoryPage from '@/Components/HistoryPage';
import Modal from '@/Components/Modal';
import { dateInputValue, formatDate, todayInTimezone } from '@/Utils/date';

const value = (input) => input ?? 0;

export default function Keluar({ nomor, items = [], locations = [], transactions, records, filters = {}, stats = {} }) {
    const { auth, appTimezone } = usePage().props;
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [deleting, setDeleting] = useState(null);
    const history = records ?? transactions;
    const isAdmin = auth.user?.roles?.some((role) => role.name?.toLowerCase().includes('admin'));
    const form = useForm({
        tanggal: todayInTimezone(appTimezone),
        item_id: '',
        location_id: '',
        jumlah: '',
        nama_pengambil: '',
        keperluan: '',
        keterangan: '',
    });

    const item = items.find((entry) => String(entry.id) === String(form.data.item_id));
    const available = useMemo(() => {
        if (!item || !form.data.location_id) return null;
        const stock = item.stocks?.find((entry) => String(entry.location_id) === String(form.data.location_id));
        return stock ? Number(stock.jumlah) : 0;
    }, [item, form.data.location_id]);
    const overStock = available !== null && Number(form.data.jumlah) > available;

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
            location_id: transaction.location_id ?? transaction.location?.id ?? '',
            jumlah: transaction.jumlah,
            nama_pengambil: transaction.nama_pengambil ?? '',
            keperluan: transaction.keperluan ?? '',
            keterangan: transaction.keterangan ?? '',
        });
        setFormOpen(true);
    }

    function submit(event) {
        event.preventDefault();
        const options = { onSuccess: () => setFormOpen(false), preserveScroll: true };
        if (editing) form.put(route('barang-keluar.update', editing.id), options);
        else form.post(route('barang-keluar.store'), options);
    }

    function confirmDelete() {
        if (!deleting) return;
        router.delete(route('barang-keluar.destroy', deleting.id), {
            onSuccess: () => setDeleting(null),
            preserveScroll: true,
        });
    }

    const columns = [
        { key: 'tanggal', label: 'Tanggal', render: (row) => formatDate(row.tanggal) },
        { key: 'nomor', label: 'No. Transaksi', render: (row) => row.nomor ?? row.nomor_transaksi ?? '-' },
        { key: 'item', label: 'Barang', render: (row) => row.item?.nama ?? row.item_nama ?? '-' },
        { key: 'jumlah', label: 'Jumlah', render: (row) => `${row.jumlah} ${row.item?.satuan ?? ''}` },
        { key: 'location', label: 'Lokasi Asal', render: (row) => row.location?.nama ?? row.location_asal?.nama ?? '-' },
        { key: 'nama_pengambil', label: 'Pengambil' },
        { key: 'keperluan', label: 'Keperluan' },
        { key: 'recorder', label: 'Dicatat Oleh', render: (row) => row.recorder?.name ?? row.user?.name ?? '-' },
    ];
    const detailFields = (row) => [
        { label: 'Tanggal', value: formatDate(row.tanggal) },
        { label: 'Nomor Transaksi', value: row.nomor ?? row.nomor_transaksi },
        { label: 'Barang', value: row.item?.nama ?? row.item_nama },
        { label: 'Jumlah', value: `${row.jumlah} ${row.item?.satuan ?? ''}` },
        { label: 'Lokasi Asal', value: row.location?.nama ?? row.location_asal?.nama },
        { label: 'Pengambil', value: row.nama_pengambil },
        { label: 'Keperluan', value: row.keperluan },
        { label: 'Keterangan', value: row.keterangan },
    ];

    return (
        <>
            <HistoryPage
                title="Barang Keluar"
                description="Riwayat pengambilan barang dari persediaan."
                actionLabel="Barang Keluar"
                actionIcon={Plus}
                onCreate={openCreate}
                filterUrl={route('barang-keluar.index')}
                filters={filters}
                filterOptions={{ locations, entities: items, entityLabel: 'Barang', entityKey: 'item_id' }}
                records={history}
                stats={[
                    { label: 'Total Transaksi', value: value(stats.total_transactions), icon: PackageMinus, tone: 'blue' },
                    { label: 'Total Unit', value: value(stats.total_units), icon: Boxes, tone: 'red' },
                    { label: 'Transaksi Bulan Ini', value: value(stats.this_month), icon: CalendarDays, tone: 'navy' },
                    { label: 'Transaksi Hari Ini', value: value(stats.today), icon: CalendarCheck, tone: 'yellow' },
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

            <Modal open={formOpen} onClose={() => setFormOpen(false)} title={editing ? 'Edit Barang Keluar' : 'Tambah Barang Keluar'} size="lg">
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <FormInput label="Tanggal" type="date" value={form.data.tanggal} onChange={(event) => form.setData('tanggal', event.target.value)} error={form.errors.tanggal} />
                        <FormInput label="Nomor Transaksi" value={editing?.nomor ?? editing?.nomor_transaksi ?? nomor ?? ''} disabled hint="Nomor transaksi tidak dapat diubah." />
                    </div>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <FormSelect label="Barang" value={form.data.item_id} onChange={(event) => form.setData('item_id', event.target.value)} error={form.errors.item_id} placeholder="Pilih barang">
                            {items.map((entry) => <option key={entry.id} value={entry.id}>{entry.nama} ({entry.kode})</option>)}
                        </FormSelect>
                        <FormSelect label="Lokasi Asal" value={form.data.location_id} onChange={(event) => form.setData('location_id', event.target.value)} error={form.errors.location_id} placeholder="Pilih lokasi">
                            {locations.map((location) => <option key={location.id} value={location.id}>{location.nama}</option>)}
                        </FormSelect>
                    </div>
                    {available !== null && (
                        <div className={`flex items-center gap-2 rounded-btn px-4 py-3 text-sm font-medium ${available <= 0 ? 'bg-danger-soft text-danger' : 'bg-primary-soft text-primary'}`}>
                            {available <= 0 ? <AlertTriangle className="h-4 w-4" /> : <PackageMinus className="h-4 w-4" />}
                            Stok tersedia: {available} {item?.satuan}
                        </div>
                    )}
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <FormInput label="Jumlah" type="number" min="1" value={form.data.jumlah} onChange={(event) => form.setData('jumlah', event.target.value)} error={form.errors.jumlah} />
                        <FormInput label="Pengambil" value={form.data.nama_pengambil} onChange={(event) => form.setData('nama_pengambil', event.target.value)} error={form.errors.nama_pengambil} placeholder="Nama pengambil" />
                    </div>
                    {overStock && <p className="flex items-center gap-2 text-sm font-medium text-danger"><AlertTriangle className="h-4 w-4" />Stok tidak mencukupi.</p>}
                    <FormInput label="Keperluan" value={form.data.keperluan} onChange={(event) => form.setData('keperluan', event.target.value)} error={form.errors.keperluan} placeholder="Keperluan pengambilan" />
                    <FormTextarea label="Keterangan" value={form.data.keterangan} onChange={(event) => form.setData('keterangan', event.target.value)} error={form.errors.keterangan} placeholder="Keterangan tambahan (opsional)" />
                    <div className="flex flex-col gap-3 pt-2 sm:flex-row sm:justify-end">
                        <Button type="button" variant="secondary" onClick={() => setFormOpen(false)}>Batal</Button>
                        <Button type="submit" disabled={form.processing || overStock}>{form.processing ? 'Menyimpan...' : editing ? 'Simpan Perubahan' : 'Simpan Barang Keluar'}</Button>
                    </div>
                </form>
            </Modal>
            <ConfirmModal open={!!deleting} onClose={() => setDeleting(null)} onConfirm={confirmDelete} title="Hapus Barang Keluar" message={`Transaksi "${deleting?.nomor ?? deleting?.nomor_transaksi ?? ''}" akan dihapus dan stok dikembalikan.`} />
        </>
    );
}
