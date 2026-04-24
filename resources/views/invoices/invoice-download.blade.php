<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice #{{ $invoice->invoice_number ?? $invoice->id }}</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            color: #000;
            font-size: 12px;
            line-height: 1.4;
            box-sizing: border-box;
        }

        * {
            box-sizing: border-box;
        }

        .invoice-container {
            max-width: 800px;
            width: 100%;
            margin: 0 auto;
            background: white;
            overflow: hidden;
            padding: 0 10px;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 30px;
            page-break-inside: avoid;
            gap: 10px;
            width: 100%;
        }

        .company-info {
            flex: 1 1 45%;
            min-width: 0;
            overflow: hidden;
        }

        .company-info h1 {
            font-size: 18px;
            font-weight: bold;
            margin: 0 0 10px 0;
        }

        .company-info p {
            margin: 2px 0;
            font-size: 11px;
        }

        .invoice-info {
            text-align: right;
            flex: 0 0 45%;
            overflow: hidden;
            word-wrap: break-word;
            padding-right: 10px;
        }

        .invoice-info h2 {
            font-size: 18px;
            font-weight: bold;
            margin: 0 0 5px 0;
        }

        .invoice-info h3 {
            font-size: 12px;
            font-weight: bold;
            margin: 0 0 8px 0;
        }

        .invoice-info p {
            margin: 2px 0;
            font-size: 11px;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .billing-section {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 30px;
            page-break-inside: avoid;
            gap: 10px;
            width: 100%;
        }

        .bill-to {
            flex: 0 0 45%;
            min-width: 0;
            overflow: hidden;
        }

        .bill-to h3 {
            font-size: 12px;
            font-weight: bold;
            margin: 0 0 8px 0;
        }

        .bill-to p {
            margin: 2px 0;
            font-size: 11px;
        }

        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }

        .items-table tbody tr {
            page-break-inside: avoid;
        }

        .items-table th {
            padding: 8px;
            text-align: left;
            font-weight: bold;
            font-size: 12px;
            border-bottom: 1px solid #000;
        }

        .items-table th.text-center {
            text-align: center;
        }

        .items-table th.text-right {
            text-align: right;
        }

        .items-table td {
            padding: 8px;
            font-size: 11px;
            border-bottom: 1px solid #ddd;
            vertical-align: top;
            page-break-inside: avoid;
        }

        .items-table td.text-center {
            text-align: center;
        }

        .items-table td.text-right {
            text-align: right;
        }

        .item-name {
            font-weight: bold;
            margin-bottom: 2px;
        }

        .item-type {
            font-size: 10px;
            color: #666;
            font-style: italic;
        }

        .totals {
            float: right;
            width: 250px;
            margin-top: 20px;
            border: 1px solid #ddd;
        }

        .totals table {
            width: 100%;
            border-collapse: collapse;
        }

        .totals td {
            padding: 8px 12px;
            font-size: 12px;
        }

        .totals .total-row {
            font-weight: bold;
            border-top: 1px solid #000;
        }

        .footer {
            clear: both;
            text-align: center;
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #ccc;
        }

        .footer p {
            margin: 5px 0;
            font-size: 12px;
        }

        @media print {
            body {
                margin: 0;
                padding: 10px;
            }

            .invoice-container {
                max-width: 100%;
            }

            .header {
                page-break-inside: avoid !important;
                display: flex !important;
                justify-content: space-between !important;
            }

            .billing-section {
                page-break-inside: avoid !important;
            }

            .items-table thead {
                display: table-header-group;
            }

            .items-table tbody tr {
                page-break-inside: avoid;
            }

            .totals {
                page-break-inside: avoid !important;
                break-inside: avoid;
            }

            .footer {
                page-break-inside: avoid !important;
            }
        }
    </style>
</head>

<body>
    <div class="invoice-container">
        <div class="header">
            <div class="company-info">
                <h1>{{ $companyName ?? 'Company Name' }}</h1>
                @if($companyProfile)
                @if($companyProfile->address)<p>{{ $companyProfile->address }}</p>@endif
                @if($companyProfile->city || $companyProfile->state || $companyProfile->zipcode)
                <p>{{ $companyProfile->city }}@if($companyProfile->state), {{ $companyProfile->state }}@endif @if($companyProfile->zipcode) {{ $companyProfile->zipcode }}@endif</p>
                @endif
                @if($companyProfile->phone)<p>Phone: {{ $companyProfile->phone }}</p>@endif
                @if($companyProfile->email)<p>Email: {{ $companyProfile->email }}</p>@endif
                @endif
            </div>
            <div class="invoice-info">
                <h2>INVOICE</h2>
                <p><strong>#{{ $invoice->invoice_number ?? 'INV-' . date('Y-m-d') . '-' . str_pad($invoice->id, 4, '0', STR_PAD_LEFT) }}</strong></p>
                <p>Date: {{ $invoice->created_at ? $invoice->created_at->format('Y-m-d') : date('Y-m-d') }}</p>
                <p>Due: {{ $invoice->due_date ? $invoice->due_date->format('Y-m-d') : date('Y-m-d', strtotime('+30 days')) }}</p>
            </div>
        </div>

        <div class="billing-section">
            <div class="bill-to">
                <h3>Client Details</h3>
                <p><strong>{{ $invoice->client->name ?? 'Client Name' }}</strong></p>
                <p>{{ $invoice->client->email ?? 'client@example.com' }}</p>
                @if($invoice->client)
                @if($invoice->client->address)<p>{{ $invoice->client->address }}</p>@endif
                @endif
            </div>
           
        </div>

        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 50%;">ITEM</th>
                    <th class="text-center" style="width: 15%;">QTY</th>
                    <th class="text-right" style="width: 17.5%;">PRICE</th>
                    <th class="text-right" style="width: 17.5%;">TOTAL</th>
                </tr>
            </thead>
            <tbody>
                @php
                $timeEntries = collect($invoiceItems)->where('type', 'time');
                $expenses = collect($invoiceItems)->where('type', 'expense');
                $otherItems = collect($invoiceItems)->whereNotIn('type', ['time', 'expense']);
                $sortedItems = $timeEntries->concat($expenses)->concat($otherItems);
                @endphp
                @forelse($sortedItems as $item)
                <tr>
                    <td>
                        <div class="item-name">{{ $item['description'] }}</div>
                        @if($item['type'] === 'time')
                        <div class="item-type">(Time Entry)</div>
                        @elseif($item['type'] === 'expense')
                        <div class="item-type">(Expense)</div>
                        @endif
                    </td>
                    <td class="text-center">{{ number_format($item['quantity'], 2) }}</td>
                    <td class="text-right">@php
                        $formattedRate = number_format($item['rate'], $currencySettings['decimalPlaces'], '.', $currencySettings['thousandsSeparator']);
                        echo $currencySettings['symbolPosition'] === 'before' 
                            ? $currencySettings['symbol'] . ($currencySettings['symbolSpace'] ? ' ' : '') . $formattedRate
                            : $formattedRate . ($currencySettings['symbolSpace'] ? ' ' : '') . $currencySettings['symbol'];
                    @endphp</td>
                    <td class="text-right">@php
                        $formattedAmount = number_format($item['amount'], $currencySettings['decimalPlaces'], '.', $currencySettings['thousandsSeparator']);
                        echo $currencySettings['symbolPosition'] === 'before' 
                            ? $currencySettings['symbol'] . ($currencySettings['symbolSpace'] ? ' ' : '') . $formattedAmount
                            : $formattedAmount . ($currencySettings['symbolSpace'] ? ' ' : '') . $currencySettings['symbol'];
                    @endphp</td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" style="text-align: center; padding: 20px;">No items found</td>
                </tr>
                @endforelse
            </tbody>
        </table>

        <div class="totals">
            <table>
                @php
                    $formatCurrency = function($amount) use ($currencySettings) {
                        $formatted = number_format($amount, $currencySettings['decimalPlaces'], '.', $currencySettings['thousandsSeparator']);
                        return $currencySettings['symbolPosition'] === 'before' 
                            ? $currencySettings['symbol'] . ($currencySettings['symbolSpace'] ? ' ' : '') . $formatted
                            : $formatted . ($currencySettings['symbolSpace'] ? ' ' : '') . $currencySettings['symbol'];
                    };
                @endphp
                <tr>
                    <td>Subtotal:</td>
                    <td style="text-align: right;">{{ $formatCurrency($invoice->subtotal ?? 0) }}</td>
                </tr>
                @if(isset($invoice->tax_amount) && $invoice->tax_amount > 0)
                <tr>
                    <td>Tax:</td>
                    <td style="text-align: right;">{{ $formatCurrency($invoice->tax_amount) }}</td>
                </tr>
                @endif
                <tr class="total-row">
                    <td><strong>TOTAL:</strong></td>
                    <td style="text-align: right;"><strong>{{ $formatCurrency($invoice->total_amount ?? 0) }}</strong></td>
                </tr>
                @if(isset($invoice->payments) && $invoice->payments->count() > 0)
                @php
                $totalPaid = $invoice->payments->sum('amount');
                $dueAmount = $invoice->total_amount - $totalPaid;
                @endphp
                <tr>
                    <td>Paid:</td>
                    <td style="text-align: right;">-{{ $formatCurrency($totalPaid) }}</td>
                </tr>
                <tr class="total-row">
                    <td><strong>Amount Due:</strong></td>
                    <td style="text-align: right;"><strong>{{ $formatCurrency($dueAmount) }}</strong></td>
                </tr>
                @endif

            </table>
        </div>

        <div class="footer">
            <p>Thank you for your business!</p>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script>
        window.addEventListener('load', function() {
            var element = document.querySelector('.invoice-container');
            var format = '{{ $format ?? '
            pdf ' }}';

            if (format === 'pdf') {
                var opt = {
                    margin: [0.5, 0.5, 0.5, 0.5],
                    filename: 'invoice-{{ $invoice->invoice_number ?? $invoice->id }}.pdf',
                    image: {
                        type: 'jpeg',
                        quality: 0.98
                    },
                    html2canvas: {
                        scale: 2,
                        useCORS: true,
                        letterRendering: true
                    },
                    jsPDF: {
                        unit: 'in',
                        format: 'a4',
                        orientation: 'portrait'
                    }
                };
                html2pdf().set(opt).from(element).save().then(function() {
                    setTimeout(() => window.close(), 1000);
                });
            }
        });
    </script>
</body>

</html>