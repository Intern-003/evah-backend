<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Invoice</title>

    <style>
        body {
            font-family: DejaVu Sans;
            background: #fdf7fa;
            padding: 25px;
            color: #2b1b1f;
        }

        .container {
            background: #fff;
            border-radius: 18px;
            padding: 25px;
            border: 1px solid #f3d2d9;
        }

        /* HEADER */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo img {
            height: 50px;
        }

        .invoice-title {
            font-size: 26px;
            font-weight: bold;
            color: #FF76B9;
        }

        .sub {
            font-size: 12px;
            color: #8b6a72;
        }

        /* SECTION */
        .section {
            margin-top: 20px;
        }

        .title {
            font-size: 13px;
            font-weight: bold;
            color: #FF76B9;
            margin-bottom: 6px;
        }

        .box {
            background: #fff5f8;
            padding: 10px;
            border-radius: 8px;
        }

        /* TABLE */
        table {
            width: 100%;
            margin-top: 20px;
            border-collapse: collapse;
        }

        th {
            background: #fff1f6;
            padding: 8px;
            font-size: 12px;
            text-align: left;
        }

        td {
            padding: 8px;
            font-size: 12px;
            border-bottom: 1px solid #f3d2d9;
        }

        /* TOTAL */
        .totals {
            margin-top: 15px;
            width: 100%;
        }

        .totals td {
            border: none;
            padding: 6px;
        }

        .grand {
            font-size: 16px;
            font-weight: bold;
            color: #FF76B9;
        }

        /* FOOTER */
        .footer {
            margin-top: 25px;
            font-size: 11px;
            display: flex;
            justify-content: space-between;
        }

        /* PAGE BREAK */
        .page-break {
            page-break-after: always;
        }
    </style>
</head>

<body>

    <div class="container">

        <!-- HEADER -->
        <div class="header">
            <div class="logo">
                <img src="{{ public_path('logo.png') }}">
            </div>

            <div style="text-align:right;">
                <div class="invoice-title">INVOICE</div>
                <div class="sub">
                    Order: {{ $order->order_number }} <br>
                    Date: {{ $order->created_at->format('d M Y') }}
                </div>
            </div>
        </div>

        <!-- CUSTOMER -->
        <div class="section">
            <div class="title">Customer</div>
            <div class="box">
                {{ $order->name }} <br>
                {{ $order->email }} <br>
                {{ $order->phone }}
            </div>
        </div>

        <!-- ADDRESS -->
        <div class="section">
            <div class="title">Delivery Address</div>
            <div class="box">
                {{ $order->address }}
            </div>
        </div>

        <!-- ITEMS -->
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Item</th>
                    <th>Rate</th>
                    <th>Qty</th>
                    <th>Total</th>
                </tr>
            </thead>

            <tbody>
                @php $subtotal = 0; @endphp

                @foreach ($order->items as $i => $item)
                    @php
                        $total = $item->price * $item->quantity;
                        $subtotal += $total;
                    @endphp

                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $item->product->name }}</td>
                        <td>₹{{ $item->price }}</td>
                        <td>{{ $item->quantity }}</td>
                        <td>₹{{ $total }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <!-- TOTALS -->
        @php
            $gst = $subtotal * 0.18;
            $grand = $subtotal + $gst;
        @endphp

        <table class="totals">
            <tr>
                <td></td>
                <td align="right">Subtotal:</td>
                <td align="right">₹{{ number_format($subtotal, 2) }}</td>
            </tr>
            <tr>
                <td></td>
                <td align="right">GST (18%):</td>
                <td align="right">₹{{ number_format($gst, 2) }}</td>
            </tr>
            <tr>
                <td></td>
                <td align="right" class="grand">Total:</td>
                <td align="right" class="grand">₹{{ number_format($grand, 2) }}</td>
            </tr>
        </table>

        <!-- QR CODE -->
        <div class="section">
            <div class="title">Scan for Order</div>
            <img src="https://api.qrserver.com/v1/create-qr-code/?size=100x100&data={{ $order->order_number }}">
        </div>

        <!-- FOOTER -->
        <div class="footer">
            <div>
                <b>Terms:</b><br>
                No returns after delivery.
            </div>

            <div style="text-align:right;">
                <b>Authorized Sign</b><br>
                Evah Fragrance
            </div>
        </div>

    </div>

</body>

</html>
