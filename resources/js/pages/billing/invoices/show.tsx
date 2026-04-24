import { PageTemplate } from '@/components/page-template';
import { usePage, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { ArrowLeft, Edit, Send, Download } from 'lucide-react';
import { toast } from '@/components/custom-toast';
import { useTranslation } from 'react-i18next';
import { hasPermission } from '@/utils/authorization';
import { formatCurrencyForCompany, formatStatusText } from '@/utils/helpers';

export default function ShowInvoice() {
  const { t } = useTranslation();
  const { invoice, auth, invoiceItems} = usePage().props as any;
  const permissions = auth?.permissions || [];

  const totalPaid = invoice.payments?.reduce((sum, payment) => sum + parseFloat(payment.amount || 0), 0) || 0;
  const dueAmount = parseFloat(invoice.total_amount || 0) - totalPaid;

  const formatAmount = (amount) => {
    return formatCurrencyForCompany(amount);
  };

  const handleSend = () => {

    router.put(route('billing.invoices.send', invoice.id), {}, {
      onSuccess: (page) => {
        if (page.props.flash.success) {
          toast.success(page.props.flash.success);
        }
        if (page.props.flash.error) {
          toast.error(page.props.flash.error);
        }
      },
      onError: (errors) => {
        toast.error(`Failed to send invoice: ${Object.values(errors).join(', ')}`);
      }
    });
  };

  const handleDownload = () => {
    window.open(route('billing.invoices.print', invoice.id) + '?download=pdf', '_blank');
  };

  const getStatusColor = (status: string) => {
    const statusColors = {
      draft: 'bg-gray-50 text-gray-700 ring-gray-600/20',
      sent: 'bg-blue-50 text-blue-700 ring-blue-600/20',
      paid: 'bg-green-50 text-green-700 ring-green-600/20',
      partial: 'bg-yellow-50 text-yellow-700 ring-yellow-600/20',
      overdue: 'bg-red-50 text-red-700 ring-red-600/20',
      cancelled: 'bg-gray-50 text-gray-700 ring-gray-600/20'
    };
    return statusColors[status as keyof typeof statusColors] || statusColors.draft;
  };

  const breadcrumbs = [
    { title: t('Dashboard'), href: route('dashboard') },
    { title: t('Billing & Invoicing'), href: route('billing.invoices.index') },
    { title: t('Invoices'), href: route('billing.invoices.index') },
    { title: t('View Invoice') }
  ];

  const pageActions = [
    {
      label: t('Back'),
      icon: <ArrowLeft className="h-4 w-4 mr-2" />,
      variant: 'outline',
      onClick: () => router.get(route('billing.invoices.index'))
    }
  ];

  return (
    <PageTemplate
      title={`${t('Invoice')} #${invoice.invoice_number || invoice.id}`}
      breadcrumbs={breadcrumbs}
      actions={pageActions}
      noPadding
    >
      <div className="space-y-6">
        {/* Invoice Header Card */}
        <Card>
          <CardContent className="p-6">
            <div className="flex justify-between items-center mb-6">
              <div>
                <p className="text-lg text-muted-foreground">#{invoice.invoice_number || invoice.id}</p>
              </div>
              <div className="flex items-center gap-4">
                <span className={`inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset ${getStatusColor(invoice.status)}`}>
                  {t(formatStatusText(invoice.status))}
                </span>
                <div className="text-right">
                  <div className="text-2xl font-bold">{formatAmount(parseFloat(invoice.total_amount || 0))}</div>
                  <div className="text-sm text-muted-foreground">{t('Total Amount')}</div>
                </div>
              </div>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
              <div>
                <h3 className="font-semibold mb-2">{t('CLIENT')}</h3>
                <div className="text-sm space-y-1">
                  <div className="font-medium">{invoice.client?.name || '-'}</div>
                  <div className="text-muted-foreground">{invoice.client?.email || '-'}</div>
                  {invoice.client?.phone && (
                    <div className="text-muted-foreground">{invoice.client.phone}</div>
                  )}
                </div>
              </div>

              <div>
                <h3 className="font-semibold mb-2">{t('DETAILS')}</h3>
                <div className="space-y-1 text-sm">
                  <div className="flex justify-between">
                    <span className="text-muted-foreground">{t('Invoice Date')}</span>
                    <span>{window.appSettings?.formatDate(invoice.invoice_date) || new Date(invoice.invoice_date).toLocaleDateString()}</span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-muted-foreground">{t('Due Date')}</span>
                    <span className={new Date(invoice.due_date) < new Date() && invoice.status !== 'paid' ? 'text-red-600' : ''}>
                      {window.appSettings?.formatDate(invoice.due_date) || new Date(invoice.due_date).toLocaleDateString()}
                    </span>
                  </div>
                  {invoice.case && (
                    <div className="flex justify-between">
                      <span className="text-muted-foreground">{t('Case')}</span>
                      <span className="text-right">{invoice.case.case_id ? `${invoice.case.case_id} - ${invoice.case.title}` : invoice.case.title}</span>
                    </div>
                  )}
                </div>

                {/* Action Buttons */}
                <div className="mt-4 p-3 bg-blue-50 rounded">
                  <div className="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
                    <div className="flex flex-wrap gap-2">
                      {hasPermission(permissions, 'view-invoices') && (
                        <Button
                          variant="outline"
                          size="sm"
                          onClick={handleDownload}
                        >
                          <Download className="h-4 w-4 mr-2" />
                          {t('Download PDF')}
                        </Button>
                      )}
                      {hasPermission(permissions, 'send-invoices') && invoice.status === 'draft' && (
                        <TooltipProvider>
                          <Tooltip delayDuration={0}>
                            <TooltipTrigger asChild>
                              <Button
                                size="sm"
                                onClick={handleSend}
                              >
                                <Send className="h-4 w-4 mr-2" />
                                {t('Send Invoice')}
                              </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                              <p>{t('Send invoice to client via email')}</p>
                            </TooltipContent>
                          </Tooltip>
                        </TooltipProvider>
                      )}
                    </div>
                    <div className="text-right sm:text-right">
                      <div className="text-lg sm:text-xl font-bold text-blue-600">{formatAmount(dueAmount)}</div>
                      <div className="text-xs sm:text-sm text-muted-foreground">{t('Amount Due')}</div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            {invoice.notes && (
              <div className="mt-4 pt-4 border-t">
                <span className="font-medium text-sm">{t('Notes')}:</span>
                <span className="text-sm text-muted-foreground ml-2">{invoice.notes}</span>
              </div>
            )}
          </CardContent>
        </Card>

        {/* Invoice Items Card */}
        <Card>
          <CardHeader>
            <h3 className="text-lg font-semibold">{t('Invoice Items')}</h3>
          </CardHeader>
          <CardContent>
            <div className="overflow-x-auto">
              <table className="min-w-full">
                <thead>
                  <tr className="border-b">
                    <th className="px-4 py-3 text-left text-sm font-semibold">{t('Description')}</th>
                    <th className="px-4 py-3 text-right text-sm font-semibold">{t('Quantity')}</th>
                    <th className="px-4 py-3 text-right text-sm font-semibold">{t('Rate')}</th>
                    <th className="px-4 py-3 text-right text-sm font-semibold">{t('Amount')}</th>
                  </tr>
                </thead>
                <tbody className="divide-y">
                  {invoiceItems?.map((item: any, index: number) => (
                    <tr key={index}>
                      <td className="px-4 py-4">
                        <div className="space-y-1">
                          <div className="font-medium">{item.description}</div>
                          {item.type === 'expense' && (
                            <div className="flex items-center gap-2">
                              <span className="inline-flex items-center rounded-md px-2 py-1 text-xs font-medium bg-orange-50 text-orange-700 ring-1 ring-inset ring-orange-600/20">{t('Expense')}</span>
                              {item.expense_date && (
                                <span className="text-xs text-muted-foreground">
                                  {window.appSettings?.formatDate(item.expense_date) || new Date(item.expense_date).toLocaleDateString()}
                                </span>
                              )}
                            </div>
                          )}
                          {item.type === 'time' && (
                            <div className="flex items-center gap-2">
                            <span className="inline-flex items-center rounded-md px-2 py-1 text-xs font-medium bg-blue-50 text-blue-700 ring-1 ring-inset ring-blue-600/20">{t('Time Entry')}</span>
                            {item.entry_date && (
                                <span className="text-xs text-muted-foreground">
                                  {window.appSettings?.formatDate(item.entry_date) || new Date(item.entry_date).toLocaleDateString()}
                                </span>
                              )}
                            </div>
                          )}
                        </div>
                      </td>
                      <td className="px-4 py-4 text-right">{item.quantity}</td>
                      <td className="px-4 py-4 text-right">{formatAmount(parseFloat(item.rate || 0))}</td>
                      <td className="px-4 py-4 text-right font-semibold">{formatAmount(parseFloat(item.amount || 0))}</td>
                    </tr>
                  ))}
                  {(!invoiceItems || invoiceItems.length === 0) && (
                    <tr>
                      <td colSpan={4} className="px-4 py-8 text-center text-muted-foreground">
                        {t('No items found')}
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>

            {/* Invoice Summary */}
            <div className="mt-6 flex justify-end">
              <div className="w-80 space-y-3">
                <div className="flex justify-between text-sm">
                  <span className="text-muted-foreground">{t('Subtotal')}</span>
                  <span className="font-medium">{formatAmount(parseFloat(invoice.subtotal || 0))}</span>
                </div>
                {invoice.tax_amount > 0 && (
                  <div className="flex justify-between text-sm">
                    <span className="text-muted-foreground">{t('Tax')}</span>
                    <span className="font-medium">{formatAmount(parseFloat(invoice.tax_amount || 0))}</span>
                  </div>
                )}
                <div className="border-t pt-3">
                  <div className="flex justify-between">
                    <span className="font-semibold">{t('Total Amount')}</span>
                    <span className="font-bold text-lg">{formatAmount(parseFloat(invoice.total_amount || 0))}</span>
                  </div>
                </div>
                {totalPaid > 0 && (
                  <div className="flex justify-between text-sm">
                    <span className="text-muted-foreground">{t('Paid')}</span>
                    <span className="font-medium text-green-600">-{formatAmount(totalPaid)}</span>
                  </div>
                )}
                {dueAmount !== parseFloat(invoice.total_amount || 0) && (
                  <div className="border-t pt-3">
                    <div className="flex justify-between">
                      <span className="font-semibold">{t('Amount Due')}</span>
                      <span className="font-bold text-lg text-blue-600">{formatAmount(dueAmount)}</span>
                    </div>
                  </div>
                )}
              </div>
            </div>
          </CardContent>
        </Card>
      </div>
    </PageTemplate>
  );
}
