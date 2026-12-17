import { Head } from '@inertiajs/react';
import AppShell from '@/AppShell';
import React, { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import Modal from '@/components/shared/Modal';
import NumberedPagination from '@/components/shared/NumberedPagination';
import { toast } from '@/components/ui/sonner';
import { cn } from '@/lib/utils';
import { Eye, Send, AlertTriangle } from 'lucide-react';
import axios from 'axios';

interface DueEmail {
    key: string;
    stage: number;
    customer: string;
    company: string | null;
    email: string;
    sendable: boolean;
    invoices: string[];
    total_due: number;
    days: number;
}

interface Status {
    enabled: boolean;
    start_date: string | null;
    per_run: number;
    from: string;
    not_sending: boolean;
    due: DueEmail[];
}

interface HistoryRow {
    id: number;
    stage: number;
    email: string;
    status: 'sent' | 'failed' | 'skipped';
    error: string | null;
    updated_at: string;
    invoice: { invoice_number: string } | null;
    customer: { name: string } | null;
}

const PAGE_SIZE = 50;

const stageStyle = (stage: number) =>
    stage === 90 ? 'bg-red-600 text-white'
    : stage === 60 ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300'
    : 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300';

const statusStyle: Record<HistoryRow['status'], string> = {
    sent:    'text-green-600',
    failed:  'text-destructive',
    skipped: 'text-muted-foreground',
};

const money = (n: number) => `Rs. ${Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const th = 'text-left text-xs font-medium text-muted-foreground px-4 py-3';
const td = 'px-4 py-3 text-sm';

function EmailRemindersPage() {
    const [status, setStatus] = useState<Status | null>(null);
    const [tab, setTab] = useState<'due' | 'waiting' | 'history'>('due');
    const [page, setPage] = useState(1);
    const [history, setHistory] = useState<{ data: HistoryRow[]; last_page: number; total: number }>({ data: [], last_page: 1, total: 0 });
    const [askEnable, setAskEnable] = useState(false);
    const [testEmail, setTestEmail] = useState('');
    const [testStage, setTestStage] = useState('90');
    const [testing, setTesting] = useState(false);

    const fetchStatus = async () => {
        try {
            const res = await axios.get('/email-reminders/status');
            setStatus(res.data);
        } catch (e) { toast.error('Failed to load email reminders.'); }
    };

    useEffect(() => { fetchStatus(); }, []);

    useEffect(() => { setPage(1); }, [tab]);

    useEffect(() => {
        if (tab !== 'history') return;
        axios.get('/email-reminders/history', { params: { page } })
            .then((res) => setHistory(res.data))
            .catch(() => toast.error('Failed to load the history.'));
    }, [tab, page]);

    const setEnabled = async (enabled: boolean) => {
        try {
            await axios.post('/email-reminders/toggle', { enabled });
            toast.success(enabled ? 'Email reminders are on.' : 'Email reminders are off.');
            setAskEnable(false);
            fetchStatus();
        } catch (e) { toast.error('Failed to change the setting.'); }
    };

    const sendTest = async () => {
        setTesting(true);
        try {
            const res = await axios.post('/email-reminders/test', { email: testEmail, stage: Number(testStage) });
            toast.success(res.data.message);
        } catch (error: any) {
            toast.error(error.response?.data?.message || 'Failed to send the test email.');
        } finally {
            setTesting(false);
        }
    };

    if (!status) return <p className="text-sm text-muted-foreground">Loading…</p>;

    const ready = status.due.filter((d) => d.sendable);
    const waiting = status.due.filter((d) => !d.sendable);
    const rows = tab === 'due' ? ready : waiting;
    const lastPage = tab === 'history' ? history.last_page : Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
    const total = tab === 'history' ? history.total : rows.length;

    return (
        <div className="space-y-4 animate-fade-in">
            {status.not_sending && (
                <div className="flex items-start gap-2 rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 text-sm">
                    <AlertTriangle className="h-4 w-4 mt-0.5 shrink-0 text-amber-600" />
                    <span>This computer is not set up to send email: messages are only written to a log file. Set the mail account in the server's .env file.</span>
                </div>
            )}

            {/* On / off */}
            <div className="bg-card rounded-xl border border-border p-4 flex items-center justify-between gap-4">
                <div>
                    <p className="text-sm font-semibold">Automatic reminders are {status.enabled ? 'on' : 'off'}</p>
                    <p className="text-xs text-muted-foreground mt-1">
                        Sent daily at 9.00 a.m. from {status.from}, at most {status.per_run} a day, when an invoice reaches 30, 60 or 90 days unpaid.
                        {status.start_date
                            ? ` Stages reached before ${status.start_date} are skipped.`
                            : ' Stages reached before the day you switch this on are skipped.'}
                    </p>
                </div>
                <Switch checked={status.enabled} onCheckedChange={(v) => (v ? setAskEnable(true) : setEnabled(false))} />
            </div>

            {/* Samples and test */}
            <div className="bg-card rounded-xl border border-border p-4 flex flex-wrap items-center gap-3">
                <span className="text-sm font-medium">Samples:</span>
                {[30, 60, 90].map((s) => (
                    <Button key={s} variant="outline" size="sm" className="h-8 text-xs gap-1.5"
                        onClick={() => window.open(`/email-reminders/preview?sample=${s}`, '_blank')}>
                        <Eye className="h-3.5 w-3.5" /> {s === 90 ? '90 days (red notice)' : `${s} days`}
                    </Button>
                ))}
                <div className="flex flex-wrap items-center gap-2 ml-auto">
                    <Input type="email" placeholder="Your email address" value={testEmail}
                        onChange={(e) => setTestEmail(e.target.value)} className="h-8 text-sm w-56" />
                    <Select value={testStage} onValueChange={setTestStage}>
                        <SelectTrigger className="w-28 h-8 text-xs"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="30">30 days</SelectItem>
                            <SelectItem value="60">60 days</SelectItem>
                            <SelectItem value="90">90 days</SelectItem>
                        </SelectContent>
                    </Select>
                    <Button size="sm" className="h-8 text-xs gap-1.5" onClick={sendTest} disabled={testing || !testEmail}>
                        <Send className="h-3.5 w-3.5" /> {testing ? 'Sending…' : 'Send me a test'}
                    </Button>
                </div>
            </div>

            {/* Tabs */}
            <div className="flex gap-1 bg-muted rounded-lg p-1 w-fit">
                {([
                    ['due', `${status.enabled ? 'Due to send' : 'Would send today'} (${ready.length})`],
                    ['waiting', `Waiting for a confirmed email (${waiting.length})`],
                    ['history', 'History'],
                ] as const).map(([key, label]) => (
                    <button key={key} onClick={() => setTab(key)}
                        className={cn('px-4 py-1.5 rounded-md text-sm font-medium transition-colors',
                            tab === key ? 'bg-background shadow-sm text-foreground' : 'text-muted-foreground hover:text-foreground')}>
                        {label}
                    </button>
                ))}
            </div>

            <div className="bg-card rounded-xl border border-border overflow-hidden">
                <div className="overflow-x-auto">
                    {tab === 'history' ? (
                        <table className="w-full">
                            <thead>
                                <tr className="border-b border-border bg-muted/50">
                                    <th className={th}>When</th>
                                    <th className={th}>Stage</th>
                                    <th className={th}>Customer</th>
                                    <th className={th}>Invoice</th>
                                    <th className={th}>Email</th>
                                    <th className={th}>Result</th>
                                </tr>
                            </thead>
                            <tbody>
                                {history.data.length === 0 ? (
                                    <tr><td colSpan={6} className="text-center py-10 text-sm text-muted-foreground">Nothing has been sent yet.</td></tr>
                                ) : history.data.map((h) => (
                                    <tr key={h.id} className="border-b border-border last:border-0 hover:bg-muted/30">
                                        <td className={cn(td, 'whitespace-nowrap')}>{new Date(h.updated_at).toLocaleString()}</td>
                                        <td className={td}><span className={cn('px-2 py-0.5 rounded-full text-xs font-medium', stageStyle(h.stage))}>{h.stage}</span></td>
                                        <td className={td}>{h.customer?.name ?? '—'}</td>
                                        <td className={cn(td, 'font-mono')}>{h.invoice?.invoice_number ?? '—'}</td>
                                        <td className={td}>{h.email}</td>
                                        <td className={cn(td, 'capitalize', statusStyle[h.status])}>
                                            {h.status}
                                            {h.error && <p className="text-xs normal-case text-muted-foreground">{h.error}</p>}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    ) : (
                        <table className="w-full">
                            <thead>
                                <tr className="border-b border-border bg-muted/50">
                                    <th className={th}>Stage</th>
                                    <th className={th}>Customer</th>
                                    <th className={th}>Invoices</th>
                                    <th className={th}>Email</th>
                                    <th className={cn(th, 'text-right')}>Total due</th>
                                    <th className={cn(th, 'text-right')}>Preview</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.length === 0 ? (
                                    <tr><td colSpan={6} className="text-center py-10 text-sm text-muted-foreground">No emails here.</td></tr>
                                ) : rows.slice((page - 1) * PAGE_SIZE, page * PAGE_SIZE).map((d) => (
                                    <tr key={d.key} className="border-b border-border last:border-0 hover:bg-muted/30">
                                        <td className={td}>
                                            <span className={cn('px-2 py-0.5 rounded-full text-xs font-medium whitespace-nowrap', stageStyle(d.stage))}>
                                                {d.stage} days
                                            </span>
                                        </td>
                                        <td className={td}>
                                            {d.customer}
                                            <p className="text-xs text-muted-foreground">{d.company}</p>
                                        </td>
                                        <td className={cn(td, 'font-mono')}>{d.invoices.join(', ')}</td>
                                        <td className={cn(td, 'break-all')}>{d.email}</td>
                                        <td className={cn(td, 'text-right whitespace-nowrap font-semibold')}>{money(d.total_due)}</td>
                                        <td className={cn(td, 'text-right')}>
                                            <button title="Preview email" className="p-1.5 rounded-lg hover:bg-muted"
                                                onClick={() => window.open(`/email-reminders/preview?key=${encodeURIComponent(d.key)}`, '_blank')}>
                                                <Eye className="h-3.5 w-3.5" />
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </div>
            </div>

            {tab === 'waiting' && waiting.length > 0 && (
                <p className="text-sm text-muted-foreground">
                    Confirm these addresses on the <a href="/customers" className="text-primary underline">Customers</a> page. Their emails then go out at the next daily run.
                </p>
            )}

            <NumberedPagination currentPage={page} lastPage={lastPage} total={total} onPageChange={setPage} />

            <Modal open={askEnable} onClose={() => setAskEnable(false)} title="Switch on email reminders?">
                <div className="space-y-4">
                    <p className="text-sm">
                        Customers with a confirmed address will be emailed about unpaid invoices every morning.
                        Payments that are not recorded in the system will be chased as unpaid, so record them first.
                    </p>
                    <div className="flex justify-end gap-2">
                        <Button variant="outline" onClick={() => setAskEnable(false)}>Cancel</Button>
                        <Button onClick={() => setEnabled(true)}>Switch on</Button>
                    </div>
                </div>
            </Modal>
        </div>
    );
}

export default function WrappedEmailRemindersPage() {
    return (
        <>
            <Head title="Email Reminders" />
            <EmailRemindersPage />
        </>
    );
}

(WrappedEmailRemindersPage as any).layout = (page: React.ReactNode) => <AppShell>{page}</AppShell>;
