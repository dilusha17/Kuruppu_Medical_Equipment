import { Head } from '@inertiajs/react';
import AppShell from '@/AppShell';
import React, { useState, useEffect, useRef } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle, CardFooter } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Combobox } from '@/components/ui/combobox';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import NumberedPagination from '@/components/shared/NumberedPagination';
import Modal from '@/components/shared/Modal';
import { Textarea } from '@/components/ui/textarea';
import { toast } from '@/components/ui/sonner';
import { useAuth } from '@/contexts/AuthContext';
import { Search, Printer, AlertCircle, CheckCircle2, Ban } from 'lucide-react';
import axios from 'axios';

interface Customer { id: number; name: string; }
interface InvoiceRow { id: number; invoice_number: string; invoice_date: string; grand_total: number; sub_total: number; is_vat_invoice_issued: boolean; }
interface InvoiceItem { id: number; quantity: number; unit_price: number; stock_batch?: { product?: { generic_name: string } }; }
interface InvoiceDetail { id: number; invoice_number: string; invoice_date: string; sub_total: number; grand_total: number; discount: number; is_vat_invoice_issued: boolean; customer?: { id: number; name: string; contact_no: string; address: string }; items: InvoiceItem[]; }
interface CustomerVat { company_name?: string; nick_name?: string; company_address?: string; company_contact?: string; vat_number?: string; }
interface InvoiceDataResponse { invoice: InvoiceDetail; customer_vat: CustomerVat | null; vat_percentage: number; vat_amount: number; total_amount: number; }


export default function TaxInvoicesPage() {
  const [customers, setCustomers] = useState<Customer[]>([]);
  const [selectedCustomerId, setSelectedCustomerId] = useState('');
  const [selectedYear, setSelectedYear] = useState(new Date().getFullYear().toString());
  const [selectedMonth, setSelectedMonth] = useState((new Date().getMonth() + 1).toString().padStart(2, '0'));
  const [searching, setSearching] = useState(false);

  const [invoices, setInvoices] = useState<InvoiceRow[]>([]);
  const [hasSearched, setHasSearched] = useState(false);
  const [selectedInvoiceId, setSelectedInvoiceId] = useState('');
  const [invoiceData, setInvoiceData] = useState<InvoiceDataResponse | null>(null);
  const [loadingData, setLoadingData] = useState(false);

  const [history, setHistory] = useState<any[]>([]);
  const [historySearch, setHistorySearch] = useState('');
  const [appliedSearch, setAppliedSearch] = useState('');
  const [historyPage, setHistoryPage] = useState(1);
  const [historyLastPage, setHistoryLastPage] = useState(1);
  const [historyCount, setHistoryCount] = useState(0);
  const historyRequest = useRef(0);

  // Voiding (owner and admin only; the server enforces this too)
  const { user } = useAuth();
  const canVoid = user?.role === 'owner' || user?.role === 'admin';
  const [voidTarget, setVoidTarget] = useState<{ id: number; number: string } | null>(null);
  const [voidReason, setVoidReason] = useState('');
  const [voiding, setVoiding] = useState(false);

  useEffect(() => {
    axios.get('/tax-invoice/customers')
      .then(res => setCustomers(Array.isArray(res.data) ? res.data : []))
      .catch(() => setCustomers([]));
  }, []);

  const handleSearchInvoices = async () => {
    if (!selectedCustomerId || !selectedYear || !selectedMonth) return;
    setSearching(true);
    setHasSearched(false);
    setInvoices([]);
    setSelectedInvoiceId('');
    setInvoiceData(null);
    try {
      const res = await axios.post('/tax-invoice/search', {
        customer_id: parseInt(selectedCustomerId),
        year: parseInt(selectedYear),
        month: parseInt(selectedMonth),
      });
      setInvoices(Array.isArray(res.data) ? res.data : []);
    } catch (e) {
      console.error(e);
    } finally {
      setSearching(false);
      setHasSearched(true);
    }
  };

  const handleInvoiceSelect = async (id: string) => {
    setSelectedInvoiceId(id);
    setInvoiceData(null);
    if (!id) return;
    setLoadingData(true);
    try {
      const res = await axios.get<InvoiceDataResponse>('/tax-invoice/data/' + id);
      setInvoiceData(res.data);
    } catch (e) {
      console.error(e);
    } finally {
      setLoadingData(false);
    }
  };

  const fetchHistory = async (page = historyPage) => {
    const request = ++historyRequest.current;
    try {
      const res = await axios.get('/tax-invoice/history', { params: { search: appliedSearch, page } });
      if (request !== historyRequest.current) return; // a newer request has started
      setHistory(res.data.data ?? []);
      setHistoryLastPage(res.data.last_page ?? 1);
      setHistoryCount(res.data.total ?? 0);
    } catch (e) {
      if (request === historyRequest.current) setHistory([]);
    }
  };

  // Search once typing pauses, starting again from the first page.
  useEffect(() => {
    const t = setTimeout(() => {
      setAppliedSearch(historySearch);
      setHistoryPage(1);
    }, 500);
    return () => clearTimeout(t);
  }, [historySearch]);

  useEffect(() => { fetchHistory(); }, [appliedSearch, historyPage]);

  const [isPrinting, setIsPrinting] = useState(false);
  const [reprintingId, setReprintingId] = useState<number | null>(null);

  const readBlobError = async (error: any): Promise<string> => {
    if (error.response?.data instanceof Blob) {
      try {
        const text = await error.response.data.text();
        const json = JSON.parse(text);
        return json.message || text;
      } catch {
        return error.message;
      }
    }
    return error.response?.data?.message || error.message;
  };

  const handlePrint = async () => {
    if (!invoiceData || !selectedInvoiceId) return;
    setIsPrinting(true);
    try {
      const response = await axios.post('/tax-invoice/generate',
        { invoice_id: selectedInvoiceId },
        { responseType: 'blob' }
      );

      const blob = new Blob([response.data], { type: 'application/pdf' });
      const url = window.URL.createObjectURL(blob);
      window.open(url, '_blank');

      // Refresh after printing
      setInvoiceData(null);
      setSelectedInvoiceId('');
      setTimeout(() => {
        handleSearchInvoices();
        // The new invoice is the newest, so show the first page.
        setHistoryPage(1);
        fetchHistory(1);
      }, 500);
    } catch (error: any) {
      console.error('Error generating Tax invoice:', error);
      const msg = await readBlobError(error);
      alert('Failed to generate Tax invoice: ' + msg);
    } finally {
      setIsPrinting(false);
    }
  };

  const handleReprint = async (id: number) => {
    setReprintingId(id);
    try {
      const response = await axios.post('/tax-invoice/reprint',
        { id },
        { responseType: 'blob' }
      );

      const blob = new Blob([response.data], { type: 'application/pdf' });
      const url = window.URL.createObjectURL(blob);
      window.open(url, '_blank');
    } catch (error: any) {
      console.error('Error reprinting Tax invoice:', error);
      const msg = await readBlobError(error);
      alert('Failed to reprint Tax invoice: ' + msg);
    } finally {
      setReprintingId(null);
    }
  };

  const closeVoid = () => {
    setVoidTarget(null);
    setVoidReason('');
  };

  const handleVoid = async () => {
    if (!voidTarget || !voidReason.trim()) return;
    setVoiding(true);
    try {
      await axios.post(`/tax-invoice/${voidTarget.id}/void`, { reason: voidReason.trim() });
      toast.success(`${voidTarget.number} voided.`);
      closeVoid();
      fetchHistory();
      // The invoice can have a new tax invoice now.
      if (hasSearched) handleSearchInvoices();
    } catch (error: any) {
      toast.error(error.response?.data?.message || 'Failed to void the tax invoice.');
    } finally {
      setVoiding(false);
    }
  };

  const years = Array.from({ length: 5 }, (_, i) => (new Date().getFullYear() - i).toString());
  const months = Array.from({ length: 12 }, (_, i) => ({
    value: (i + 1).toString().padStart(2, '0'),
    label: new Date(2000, i, 1).toLocaleString('default', { month: 'long' }),
  }));

  const inv = invoiceData?.invoice;
  const cvat = invoiceData?.customer_vat;

  return (
    <AppShell>
      <Head title="Tax Invoices" />
      <div className="p-6 max-w-5xl mx-auto space-y-6">
        <h1 className="text-3xl font-bold">Tax Invoices</h1>
        <Tabs defaultValue="generate" className="w-full">
          <TabsList>
            <TabsTrigger value="generate">Generate Tax Invoice</TabsTrigger>
            <TabsTrigger value="history">History</TabsTrigger>
          </TabsList>

          {/* ── Generate Tab ─────────────────────────────────────────────── */}
          <TabsContent value="generate" className="space-y-5 mt-4">

            {/* Section 1 – Search */}
            <Card>
              <CardHeader><CardTitle>Step 1 — Search Invoices</CardTitle></CardHeader>
              <CardContent>
                <div className="flex flex-wrap gap-4 items-end">
                  <div className="flex-1 min-w-[200px]">
                    <Label className="mb-1 block">Customer</Label>
                    <Combobox
                      options={customers.map(c => ({ value: c.id.toString(), label: c.name }))}
                      value={selectedCustomerId}
                      onValueChange={setSelectedCustomerId}
                      placeholder="Select Customer"
                      searchPlaceholder="Search customers..."
                      className="w-full"
                    />
                  </div>
                  <div className="w-36">
                    <Label className="mb-1 block">Year</Label>
                    <Select value={selectedYear} onValueChange={setSelectedYear}>
                      <SelectTrigger><SelectValue placeholder="Year" /></SelectTrigger>
                      <SelectContent>
                        {years.map(y => <SelectItem key={y} value={y}>{y}</SelectItem>)}
                      </SelectContent>
                    </Select>
                  </div>
                  <div className="w-40">
                    <Label className="mb-1 block">Month</Label>
                    <Select value={selectedMonth} onValueChange={setSelectedMonth}>
                      <SelectTrigger><SelectValue placeholder="Month" /></SelectTrigger>
                      <SelectContent>
                        {months.map(m => <SelectItem key={m.value} value={m.value}>{m.label}</SelectItem>)}
                      </SelectContent>
                    </Select>
                  </div>
                  <Button onClick={handleSearchInvoices} disabled={searching || !selectedCustomerId}>
                    <Search className="w-4 h-4 mr-2" />
                    {searching ? 'Searching…' : 'Search'}
                  </Button>
                </div>
              </CardContent>
            </Card>

            {/* Section 2 – Invoice Selector */}
            {hasSearched && (
              <Card>
                <CardHeader><CardTitle>Step 2 — Select Invoice</CardTitle></CardHeader>
                <CardContent>
                  {invoices.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No invoices found for the selected customer, year and month.</p>
                  ) : (
                    <Select value={selectedInvoiceId} onValueChange={handleInvoiceSelect}>
                      <SelectTrigger className="w-full">
                        <SelectValue placeholder="Select an invoice…" />
                      </SelectTrigger>
                      <SelectContent>
                        {invoices.map(inv => (
                          <SelectItem key={inv.id} value={inv.id.toString()}>
                            {inv.invoice_number} &nbsp;|&nbsp; {inv.invoice_date} &nbsp;|&nbsp; LKR {Number(inv.grand_total).toLocaleString()}
                            {inv.is_vat_invoice_issued ? '  ✓ VAT issued' : ''}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  )}
                </CardContent>
              </Card>
            )}

            {/* Sections 3‑5 — Invoice Details (shown when an invoice is selected) */}
            {loadingData && (
              <p className="text-muted-foreground text-sm text-center">Loading invoice data…</p>
            )}

            {invoiceData && !loadingData && (
              <>
                {/* Section 3 – Customer / Company Info */}
                <Card>
                  <CardHeader>
                    <div className="flex items-center justify-between">
                      <CardTitle>Step 3 — Customer &amp; Company Details</CardTitle>
                      {inv?.is_vat_invoice_issued && (
                        <Badge variant="secondary" className="flex items-center gap-1">
                          <CheckCircle2 className="w-3 h-3" /> Tax Invoice Already Issued
                        </Badge>
                      )}
                    </div>
                  </CardHeader>
                  <CardContent>
                    <div className="grid grid-cols-2 gap-6">
                      <div className="space-y-1">
                        <p className="text-xs text-muted-foreground uppercase tracking-wide font-semibold">Customer</p>
                        <p className="font-medium">{inv?.customer?.name}</p>
                        <p className="text-sm">{inv?.customer?.contact_no}</p>
                        <p className="text-sm">{inv?.customer?.address}</p>
                      </div>
                      {cvat && (
                        <div className="space-y-1">
                          <p className="text-xs text-muted-foreground uppercase tracking-wide font-semibold">Company (VAT)</p>
                          <p className="font-medium">{cvat.company_name}</p>
                          <p className="text-sm">{cvat.company_address}</p>
                          <p className="text-sm">{cvat.company_contact}</p>
                          <p className="text-sm font-mono">VAT No: {cvat.vat_number}</p>
                        </div>
                      )}
                    </div>
                  </CardContent>
                </Card>

                {/* Section 4 – Invoice Items */}
                <Card>
                  <CardHeader><CardTitle>Step 4 — Invoice Items</CardTitle></CardHeader>
                  <CardContent>
                    <div className="overflow-x-auto">
                      <table className="w-full text-sm border-collapse">
                        <thead>
                          <tr className="border-b bg-muted/50">
                            <th className="p-2 text-left">#</th>
                            <th className="p-2 text-left">Product</th>
                            <th className="p-2 text-right">Qty</th>
                            <th className="p-2 text-right">Unit Price (LKR)</th>
                            <th className="p-2 text-right">Amount (LKR)</th>
                          </tr>
                        </thead>
                        <tbody>
                          {inv?.items?.map((item, idx) => (
                            <tr key={item.id} className="border-b hover:bg-muted/30">
                              <td className="p-2">{idx + 1}</td>
                              <td className="p-2">{item.stock_batch?.product?.generic_name ?? 'N/A'}</td>
                              <td className="p-2 text-right">{item.quantity}</td>
                              <td className="p-2 text-right">{Number(item.unit_price).toLocaleString()}</td>
                              <td className="p-2 text-right">{(item.quantity * item.unit_price).toLocaleString()}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  </CardContent>
                </Card>

                {/* Section 5 – Totals / Summary + Print */}
                <Card>
                  <CardHeader><CardTitle>Step 5 — VAT Summary</CardTitle></CardHeader>
                  <CardContent>
                    <div className="max-w-sm ml-auto space-y-2 text-sm">
                      <div className="flex justify-between">
                        <span className="text-muted-foreground">Sub Total</span>
                        <span>LKR {Number(inv?.sub_total).toLocaleString()}</span>
                      </div>
                      {(inv?.discount ?? 0) > 0 && (
                        <div className="flex justify-between text-red-600">
                          <span>Discount</span>
                          <span>- LKR {Number(inv?.discount).toLocaleString()}</span>
                        </div>
                      )}
                      <div className="flex justify-between">
                        <span className="text-muted-foreground">VAT ({invoiceData.vat_percentage}%)</span>
                        <span>LKR {Number(invoiceData.vat_amount).toLocaleString()}</span>
                      </div>
                      <div className="flex justify-between font-bold border-t pt-2 text-base">
                        <span>Total (incl. VAT)</span>
                        <span>LKR {Number(invoiceData.total_amount).toLocaleString()}</span>
                      </div>
                    </div>
                  </CardContent>
                  <CardFooter className="pt-0">
                    {inv?.is_vat_invoice_issued ? (
                      <div className="flex items-center gap-2 text-amber-600 text-sm w-full">
                        <AlertCircle className="w-4 h-4 shrink-0" />
                        A Tax invoice has already been issued for this regular invoice.
                      </div>
                    ) : (
                      <Button onClick={handlePrint} disabled={isPrinting} className="w-full" size="lg">
                        <Printer className="w-5 h-5 mr-2" /> {isPrinting ? 'Generating...' : 'Print Tax Invoice'}
                      </Button>
                    )}
                  </CardFooter>
                </Card>
              </>
            )}
          </TabsContent>

          {/* ── History Tab ──────────────────────────────────────────────── */}
          <TabsContent value="history" className="space-y-6 mt-4">
            <Card>
              <CardHeader>
                <div className="flex justify-between items-center">
                  <CardTitle>Generated Tax Invoices</CardTitle>
                  <div className="w-64">
                    <Input placeholder="Search by tax invoice no. or customer…" value={historySearch} onChange={e => setHistorySearch(e.target.value)} />
                  </div>
                </div>
              </CardHeader>
              <CardContent>
                <div className="overflow-x-auto">
                  <table className="w-full text-left border-collapse text-sm">
                    <thead>
                      <tr className="border-b bg-muted/50">
                        <th className="p-2">Date</th>
                        <th className="p-2">Tax Invoice No</th>
                        <th className="p-2">Regular Invoice No</th>
                        <th className="p-2">Customer</th>
                        <th className="p-2 text-right">Total (LKR)</th>
                        <th className="p-2 text-center">Actions</th>
                      </tr>
                    </thead>
                    <tbody>
                      {history.map(h => (
                        <tr key={h.id} className={`border-b hover:bg-muted/30 ${h.voided_at ? 'text-muted-foreground' : ''}`}>
                          <td className="p-2">{new Date(h.created_at).toLocaleDateString()}</td>
                          <td className="p-2 font-mono text-xs">
                            {h.vat_invoice_number}
                            {h.voided_at && <div className="mt-1 font-sans">{h.void_reason}</div>}
                          </td>
                          <td className="p-2">{h.invoice?.invoice_number}</td>
                          <td className="p-2">{h.customer?.name}</td>
                          <td className={`p-2 text-right ${h.voided_at ? 'line-through' : ''}`}>{Number(h.total_amount).toLocaleString()}</td>
                          <td className="p-2 text-center whitespace-nowrap">
                            {h.voided_at ? (
                              <Badge variant="destructive">Voided</Badge>
                            ) : (
                              <>
                                <Button
                                  onClick={() => handleReprint(h.id)}
                                  disabled={reprintingId === h.id}
                                  variant="ghost"
                                  size="sm"
                                  title="Reprint"
                                >
                                  <Printer className="w-4 h-4" />
                                </Button>
                                {canVoid && (
                                  <Button
                                    onClick={() => setVoidTarget({ id: h.id, number: h.vat_invoice_number })}
                                    variant="ghost"
                                    size="sm"
                                    title="Void"
                                    className="hover:text-destructive"
                                  >
                                    <Ban className="w-4 h-4" />
                                  </Button>
                                )}
                              </>
                            )}
                          </td>
                        </tr>
                      ))}
                      {history.length === 0 && (
                        <tr><td colSpan={6} className="p-6 text-center text-muted-foreground">No Tax invoices found.</td></tr>
                      )}
                    </tbody>
                  </table>
                </div>
                <div className="mt-4">
                  <NumberedPagination currentPage={historyPage} lastPage={historyLastPage} total={historyCount} onPageChange={setHistoryPage} />
                </div>
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>

        <Modal open={!!voidTarget} onClose={closeVoid} title={`Void ${voidTarget?.number ?? ''}`}>
          <div className="space-y-4">
            <p className="text-sm text-muted-foreground">
              The number stays used and the invoice summary shows it with a value of 0. A new tax invoice can
              then be generated for the same invoice. This cannot be undone.
            </p>
            <div>
              <Label htmlFor="void-reason" className="mb-1 block">Reason</Label>
              <Textarea id="void-reason" value={voidReason} maxLength={255} rows={3}
                onChange={e => setVoidReason(e.target.value)} placeholder="Why is this tax invoice being voided?" />
            </div>
            <div className="flex justify-end gap-2">
              <Button variant="outline" onClick={closeVoid}>Cancel</Button>
              <Button variant="destructive" onClick={handleVoid} disabled={voiding || !voidReason.trim()}>
                {voiding ? 'Voiding…' : 'Void tax invoice'}
              </Button>
            </div>
          </div>
        </Modal>
      </div>
    </AppShell>
  );
}
