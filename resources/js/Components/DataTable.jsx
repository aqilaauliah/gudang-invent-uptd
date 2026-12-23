import { TableSkeleton } from '@/Components/Skeleton';

export default function DataTable({ columns, rows, rowKey = 'id', actions, loading = false }) {
    if (loading) {
        return (
            <div className="rounded-card border border-line bg-white p-5 shadow-card">
                <TableSkeleton />
            </div>
        );
    }

    return (
        <div className="overflow-hidden rounded-card border border-line bg-white shadow-card">
            <div className="hidden overflow-x-auto md:block">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-line bg-surface text-xs uppercase tracking-wide text-muted">
                            {columns.map((column) => (
                                <th key={column.key} className="whitespace-nowrap px-5 py-3.5 font-semibold">
                                    {column.label}
                                </th>
                            ))}
                            {actions && <th className="px-5 py-3.5 text-right font-semibold">Aksi</th>}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {rows.map((row) => (
                            <tr key={row[rowKey]} className="transition hover:bg-surface">
                                {columns.map((column) => (
                                    <td key={column.key} className="px-5 py-3.5 text-muted">
                                        {column.render ? column.render(row) : row[column.key] ?? '-'}
                                    </td>
                                ))}
                                {actions && (
                                    <td className="px-5 py-3.5">
                                        <div className="flex items-center justify-end gap-1">{actions(row)}</div>
                                    </td>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <ul className="divide-y divide-line md:hidden">
                {rows.map((row) => (
                    <li key={row[rowKey]} className="space-y-3 p-4">
                        {columns.map((column) => (
                            <div key={column.key} className="flex items-start justify-between gap-4">
                                <span className="shrink-0 text-xs font-medium text-muted">{column.label}</span>
                                <span className="text-right text-sm text-ink">
                                    {column.render ? column.render(row) : row[column.key] ?? '-'}
                                </span>
                            </div>
                        ))}
                        {actions && <div className="flex justify-end gap-1 border-t border-line pt-2">{actions(row)}</div>}
                    </li>
                ))}
            </ul>
        </div>
    );
}
