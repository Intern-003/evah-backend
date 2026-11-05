<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Invoice - {{ $order->order_number }}</title>

    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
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
            border-bottom: 1px solid #f3d2d9;
        }

        td {
            padding: 8px;
            font-size: 12px;
            border-bottom: 1px solid #f3d2d9;
        }

        /* TOTALS */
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
            margin-top: 40px;
            font-size: 11px;
        }
        
        .qr-code {
            margin-top: 10px;
        }
    </style>
</head>

<body>

    <div class="container">

        <!-- HEADER (Using Table for PDF Compatibility) -->
        <table style="margin-top: 0; border: none;">
            <tr>
                <td style="border: none; padding: 0; width: 50%;">
                    <!-- Your Logo URL -->
                    <img src="https://evahfragrance.com/evah_backend/public/storage/logo/evah_logo.png" height="50" alt="Evah Logo">
                </td>
                <td style="border: none; padding: 0; text-align: right; width: 50%;">
                    <div class="invoice-title">INVOICE</div>
                    <div class="sub">
                        Order: {{ $order->order_number }} <br>
                        Date: {{ $order->created_at->format('d M Y') }}
                    </div>
                </td>
            </tr>
        </table>

        <!-- CUSTOMER -->
        <div class="section">
            <div class="title">Customer Details</div>
            <div class="box">
                <strong>{{ $order->name }}</strong> <br>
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
                    <th width="5%">#</th>
                    <th width="45%">Item</th>
                    <th width="15%">Rate</th>
                    <th width="10%">Qty</th>
                    <th width="25%" style="text-align: right;">Total</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($order->items as $i => $item)
                    @php
                        $total = $item->price * $item->quantity;
                    @endphp

                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>
                            {{ $item->product->name ?? 'Product' }}
                            @if($item->variant)
                                <br><small style="color: #8b6a72;">({{ $item->variant->name }})</small>
                            @endif
                        </td>
                        <td>₹{{ number_format($item->price, 2) }}</td>
                        <td>{{ $item->quantity }}</td>
                        <td align="right">₹{{ number_format($total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <!-- TOTALS (Using Database values for accuracy) -->
        <table class="totals">
            <tr>
                <td width="70%"></td>
                <td align="right" style="color: #6d4b53;">Subtotal:</td>
                <td align="right" width="15%">₹{{ number_format($order->subtotal, 2) }}</td>
            </tr>
            
            @if($order->discount > 0)
            <tr>
                <td></td>
                <td align="right" style="color: #22c55e;">Discount:</td>
                <td align="right" style="color: #22c55e;">- ₹{{ number_format($order->discount, 2) }}</td>
            </tr>
            @endif

            <tr>
                <td></td>
                <td align="right" style="color: #6d4b53;">Shipping:</td>
                <td align="right">
                    {{ $order->shipping == 0 ? 'Free' : '₹' . number_format($order->shipping, 2) }}
                </td>
            </tr>
            <tr>
                <td></td>
                <td align="right" style="color: #6d4b53;">GST (18%):</td>
                <td align="right">₹{{ number_format($order->gst, 2) }}</td>
            </tr>
            <tr>
                <td></td>
                <td align="right" class="grand" style="padding-top: 15px;">Total:</td>
                <td align="right" class="grand" style="padding-top: 15px;">₹{{ number_format($order->total, 2) }}</td>
            </tr>
        </table>

        <!-- QR CODE -->
        <div class="section">
            <div class="title">Scan for Order</div>
            <!-- URL encoded QR Code -->
            <img class="qr-code" src="https://api.qrserver.com/v1/create-qr-code/?size=100x100&data={{ urlencode($order->order_number) }}" alt="Order QR">
        </div>

        <!-- FOOTER (Using Table for PDF Compatibility) -->
        <table class="footer" style="margin-top: 40px; border: none;">
            <tr>
                <td style="border: none; padding: 0; width: 50%; text-align: left;">
                    <b>Terms:</b><br>
                    No returns after delivery.
                </td>
                <td style="border: none; padding: 0; width: 50%; text-align: right;">
                    <b>Authorized Sign</b><br>
                    Evah Fragrance
                </td>
            </tr>
        </table>

    </div>

</body>
</html>