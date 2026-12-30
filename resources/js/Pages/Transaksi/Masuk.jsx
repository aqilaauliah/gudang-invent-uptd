import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Eye, PackagePlus, Pencil, Trash2, Boxes, CalendarDays, CalendarCheck, Plus } from 'lucide-react';
import Button from '@/Components/Button';
import ConfirmModal from '@/Components/ConfirmModal';
import FormInput from '@/Components/FormInput';
import FormSelect from '@/Components/FormSelect';
import FormTextarea from '@/Components/FormTextarea';
import HistoryPage from '@/Components/HistoryPage';
import Modal from '@/Components/Modal';
import { dateInputValue, formatDate, todayInTimezone } from '@/Utils/date';

const value = (input) => input ?? 0;

export default function Masuk({ nomor, items = [], locations = [], transactions, records, filters = {}, stats = {} }) {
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
        sumber_supplier: '',
        no_dokumen: '',
        keterangan: '',
    });

    const selectedItem = items.find((item) => String(item.id) === String(form.data.item_id));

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
            sumber_supplier: transaction.sumber_supplier ?? '',
            no_dokumen: transaction.no_dokumen ?? '',
            keterangan: transaction.keterangan ?? '',
        });
        setFormOpen(true);
    }

    function submit(event) {
        event.preventDefault();
        const options = { onSuccess: () => setFormOpen(false), preserveScroll: true };
        if (editing) form.put(route('barang-masuk.update', editing.id), options);
        else form.post(route('barang-masuk.store'), options);
    }

    function confirmDelete() {
        if (!deleting) return;
        router.delete(route('barang-masuk.destroy', deleting.id), {
            onSuccess: () => setDeleting(null),
            preserveScroll: true,
        });
    }

    const columns = [
        { key: 'tanggal', label: 'Tanggal', render: (row) => formatDate(row.tanggal) },
        { key: 'nomor', label: 'No. Transaksi', render: (row) => row.nomor ?? row.nomor_transaksi ?? '-' },
        { key: 'item', label: 'Barang', render: (row) => row.item?.nama ?? row.item_nama ?? '-' },
        { key: 'jumlah', label: 'Jumlah', render: (row) => `${row.jumlah} ${row.item?.satuan ?? ''}` },
        { key: 'location', label: 'Lokasi Tujuan', render: (row) => row.location?.nama ?? row.location_tujuan?.nama ?? '-' },
        { key: 'sumber_supplier', label: 'Sumber / Supplier' },
        { key: 'recorder', label: 'Dicatat Oleh', render: (row) => row.recorder?.name ?? row.user?.name ?? '-' },
    ];
    const detailFields = (row) => [
        { label: 'Tanggal', value: formatDate(row.tanggal) },
        { label: 'Nomor Transaksi', value: row.nomor ?? row.nomor_transaksi },
        { label: 'Barang', value: row.item?.nama ?? row.item_nama },
        { label: 'Jumlah', value: `${row.jumlah} ${row.item?.satuan ?? ''}` },
        { label: 'Lokasi Tujuan', value: row.location?.nama ?? row.location_tujuan?.nama },
        { label: 'Sumber / Supplier', value: row.sumber_supplier },
        { label: 'Nomor Dokumen', value: row.no_dokumen },
        { label: 'Keterangan', value: row.keterangan },
    ];

    return (
        <>
            <HistoryPage
                title="Barang Masuk"
                description="Riwayat barang yang diterima di gudang."
                actionLabel="Barang Masuk"
                actionIcon={Plus}
                onCreate={openCreate}
                filterUrl={route('barang-masuk.index')}
                filters={filters}
                filterOptions={{ locations, entities: items, entityLabel: 'Barang', entityKey: 'item_id' }}
                records={history}
                stats={[
                    { label: 'Total Transaksi', value: value(stats.total_transactions), icon: PackagePlus, tone: 'blue' },
                    { label: 'Total Unit', value: value(stats.total_units), icon: Boxes, tone: 'green' },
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

            <Modal open={formOpen} onClose={() => setFormOpen(false)} title={editing ? 'Edit Barang Masuk' : 'Tambah Barang Masuk'} size="lg">
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <FormInput label="Tanggal" type="date" value={form.data.tanggal} onChange={(event) => form.setData('tanggal', event.target.value)} error={form.errors.tanggal} />
                        <FormInput label="Nomor Transaksi" value={editing?.nomor ?? editing?.nomor_transaksi ?? nomor ?? ''} disabled hint="Nomor transaksi tidak dapat diubah." />
                    </div>
                    <FormSelect label="Barang" value={form.data.item_id} onChange={(event) => form.setData('item_id', event.target.value)} error={form.errors.item_id} placeholder="Pilih barang">
                        {items.map((item) => <option key={item.id} value={item.id}>{item.nama} ({item.kode})</option>)}
                    </FormSelect>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <FormInput label="Jumlah" type="number" min="1" value={form.data.jumlah} onChange={(event) => form.setData('jumlah', event.target.value)} error={form.errors.jumlah} />
                        <FormInput label="Satuan" value={selectedItem?.satuan ?? '-'} disabled />
                    </div>
                    <FormSelect label="Lokasi Tujuan" value={form.data.location_id} onChange={(event) => form.setData('location_id', event.target.value)} error={form.errors.location_id} placeholder="Pilih lokasi">
                        {locations.map((location) => <option key={location.id} value={location.id}>{location.nama}</option>)}
                    </FormSelect>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <FormInput label="Sumber / Supplier" value={form.data.sumber_supplier} onChange={(event) => form.setData('sumber_supplier', event.target.value)} error={form.errors.sumber_supplier} placeholder="Nama supplier" />
                        <FormInput label="Nomor Dokumen" value={form.data.no_dokumen} onChange={(event) => form.setData('no_dokumen', event.target.value)} error={form.errors.no_dokumen} placeholder="No. surat / SPB" />
                    </div>
                    <FormTextarea label="Keterangan" value={form.data.keterangan} onChange={(event) => form.setData('keterangan', event.target.value)} error={form.errors.keterangan} placeholder="Keterangan tambahan (opsional)" />
                    <div className="flex flex-col gap-3 pt-2 sm:flex-row sm:justify-end">
                        <Button type="button" variant="secondary" onClick={() => setFormOpen(false)}>Batal</Button>
                        <Button type="submit" disabled={form.processing}>{form.processing ? 'Menyimpan...' : editing ? 'Simpan Perubahan' : 'Simpan Barang Masuk'}</Button>
                    </div>
                </form>
            </Modal>
            <ConfirmModal open={!!deleting} onClose={() => setDeleting(null)} onConfirm={confirmDelete} title="Hapus Barang Masuk" message={`Transaksi "${deleting?.nomor ?? deleting?.nomor_transaksi ?? ''}" akan dihapus dan stok disesuaikan.`} />
        </>
    );
}
