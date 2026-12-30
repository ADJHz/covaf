<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            size: letter portrait;
            margin: 0.4in 0.5in 0.45in;
        }

        * {
            box-sizing: border-box;
        }

        body {
            color: #202020;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8.5pt;
            line-height: 1.32;
            margin: 0;
        }

        .front-page {
            height: 10.1in;
            position: relative;
        }

        .watermark {
            height: 5.7in;
            left: 1.35in;
            position: absolute;
            top: 1.65in;
            width: 4.98in;
            z-index: 0;
        }

        .front-content {
            position: relative;
            z-index: 1;
        }

        .logo {
            display: block;
            height: auto;
            margin: 0 auto 5px;
            width: 100%;
        }

        .top-ornament {
            display: block;
            height: 0.17in;
            margin: 0 0 12px;
            width: 100%;
        }

        .office-meta {
            margin-bottom: 12px;
            width: 100%;
        }

        .office-meta td {
            border: 0;
            padding: 1px 0;
            vertical-align: top;
        }

        .office-meta .area {
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            width: 53%;
        }

        .office-meta .number {
            font-weight: bold;
            text-align: right;
            width: 47%;
        }

        .date-line {
            margin: 8px 0 15px;
            text-align: right;
        }

        .recipient {
            font-weight: bold;
            line-height: 1.4;
            margin: 0 0 12px;
            text-transform: uppercase;
        }

        .subject {
            font-weight: bold;
            margin: 0 0 8px;
        }

        .paragraph {
            margin: 0 0 9px;
            text-align: justify;
        }

        .summary {
            border-collapse: collapse;
            margin: 9px 0 11px;
            table-layout: fixed;
            width: 100%;
        }

        .summary th,
        .summary td {
            border: 0.6pt solid #4d4d4d;
            padding: 5px 5px;
            vertical-align: top;
        }

        .summary th {
            background: #e8edf2;
            font-size: 7pt;
            text-align: center;
            text-transform: uppercase;
        }

        .summary .count,
        .summary .money {
            text-align: center;
            vertical-align: middle;
        }

        .summary .amount-words {
            font-size: 7.3pt;
            text-transform: uppercase;
        }

        .summary tfoot td {
            background: #f3f5f7;
            font-weight: bold;
        }

        .closing {
            margin-top: 8px;
            text-align: justify;
        }

        .signoff {
            margin-top: 9px;
            text-align: center;
        }

        .signature-space {
            height: 45px;
        }

        .signature-name {
            font-weight: bold;
            text-transform: uppercase;
        }

        .signature-role {
            font-size: 7.5pt;
            text-transform: uppercase;
        }

        .page-footer {
            border-top: 0.5pt solid #888;
            bottom: 0;
            color: #555;
            font-size: 6.5pt;
            left: 0;
            padding-top: 4px;
            position: absolute;
            right: 0;
            text-align: center;
        }

        .detail-page {
            page-break-before: always;
        }

        .detail-heading {
            font-size: 11pt;
            font-weight: bold;
            margin: 11px 0 3px;
            text-align: center;
            text-transform: uppercase;
        }

        .detail-office-number {
            font-size: 8pt;
            margin: 0 0 11px;
            text-align: center;
        }

        .details {
            border-collapse: collapse;
            font-size: 7.3pt;
            table-layout: fixed;
            width: 100%;
        }

        .details th,
        .details td {
            border: 0.6pt solid #505050;
            padding: 4px 3px;
            vertical-align: middle;
        }

        .details th {
            background: #e8edf2;
            font-size: 6.5pt;
            text-align: center;
            text-transform: uppercase;
        }

        .details .cost-center {
            background: #f1f3f5;
            font-weight: bold;
            text-align: left;
        }

        .details .center {
            text-align: center;
        }

        .details .money {
            text-align: right;
            white-space: nowrap;
        }

        .details .group-total td,
        .details tfoot td {
            background: #f3f5f7;
            font-weight: bold;
        }

        .details tr {
            page-break-inside: avoid;
        }

        .bottom-ornament {
            bottom: -0.32in;
            display: block;
            height: 0.25in;
            left: 0;
            position: fixed;
            width: 100%;
        }
    </style>
</head>
<body>
    <section class="front-page">
        <img class="watermark" src="{{ $watermarkDataUri }}" alt="">
        <div class="front-content">
            <img class="logo" src="{{ $logoDataUri }}" alt="Gobierno del Estado de México y Secretaría de Seguridad">
            <img class="top-ornament" src="{{ $topOrnamentDataUri }}" alt="">

            <table class="office-meta">
                <tr>
                    <td class="area">
                        Dirección de Servicios Generales y Apoyo Logístico<br>
                        Departamento de Control Vehicular
                    </td>
                    <td class="number">OFICIO No. {{ $officeNumber }}</td>
                </tr>
            </table>

            <p class="date-line">Toluca de Lerdo, México, a {{ $date }}.</p>

            <p class="recipient">
                A quien corresponda:<br>
                Presente.
            </p>

            <p class="subject">Asunto: Solicitud de trámite de pago.</p>
            <p class="paragraph">
                Por medio del presente, solicito atentamente se realicen las gestiones administrativas
                correspondientes para el trámite de pago de las facturas que se relacionan a continuación,
                derivadas de los servicios de mantenimiento y reparación de vehículos oficiales:
            </p>

            <table class="summary">
                <thead>
                    <tr>
                        <th style="width: 7%;">Cant.</th>
                        <th style="width: 25%;">Proveedor</th>
                        <th style="width: 42%;">Importe con letra</th>
                        <th style="width: 26%;">Importe</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($summaryRows as $row)
                        <tr>
                            <td class="count">{{ $row['invoiceCount'] }}</td>
                            <td>{{ $row['vendor'] }}</td>
                            <td class="amount-words">{{ $row['amountInWords'] }}</td>
                            <td class="money">{{ $row['amount'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td class="count">{{ $totalInvoiceCount }}</td>
                        <td colspan="2">Total: {{ $totalAmountInWords }}</td>
                        <td class="money">{{ $totalAmount }}</td>
                    </tr>
                </tfoot>
            </table>

            <p class="paragraph">
                El desglose de las órdenes de trabajo, facturas, centros de costos e importes se integra
                en la segunda página del presente oficio para su revisión y seguimiento.
            </p>

            <p class="closing">
                Sin otro particular, agradezco la atención brindada y quedo a sus órdenes para cualquier
                aclaración relacionada con la documentación soporte.
            </p>

            <p class="signoff">Atentamente</p>
            <div class="signature-space"></div>
            <div class="signature-name">Departamento de Control Vehicular</div>
            <div class="signature-role">Dirección de Servicios Generales y Apoyo Logístico</div>

            <div class="page-footer">
                Secretaría de Seguridad · Gobierno del Estado de México · Oficio {{ $officeNumber }}
            </div>
        </div>
    </section>

    <section class="detail-page">
        <img class="logo" src="{{ $logoDataUri }}" alt="Gobierno del Estado de México y Secretaría de Seguridad">
        <h1 class="detail-heading">Desglose del oficio</h1>
        <p class="detail-office-number">OFICIO No. {{ $officeNumber }}</p>

        <table class="details">
            <thead>
                <tr>
                    <th style="width: 16%;">Tipo de reparación</th>
                    <th style="width: 13%;">Orden de trabajo</th>
                    <th style="width: 12%;">Placa</th>
                    <th style="width: 17%;">Factura</th>
                    <th style="width: 12%;">Fecha</th>
                    <th style="width: 20%;">Importe</th>
                    <th style="width: 10%;">Cantidad</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($detailGroups as $group)
                    <tr>
                        <td class="cost-center" colspan="7">Centro de costos: {{ $group['costCenter'] }}</td>
                    </tr>
                    @foreach ($group['rows'] as $row)
                        <tr>
                            <td>{{ $row['repairType'] }}</td>
                            <td class="center">{{ $row['orderNumber'] }}</td>
                            <td class="center">{{ $row['licensePlate'] }}</td>
                            <td>{{ $row['invoiceNumber'] }}</td>
                            <td class="center">{{ $row['invoiceDate'] }}</td>
                            <td class="money">{{ $row['amount'] }}</td>
                            <td class="center">1</td>
                        </tr>
                    @endforeach
                    <tr class="group-total">
                        <td colspan="5">Subtotal del centro de costos</td>
                        <td class="money">{{ $group['amount'] }}</td>
                        <td class="center">{{ $group['invoiceCount'] }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5">Total general</td>
                    <td class="money">{{ $totalAmount }}</td>
                    <td class="center">{{ $totalInvoiceCount }}</td>
                </tr>
            </tfoot>
        </table>

        <img class="bottom-ornament" src="{{ $bottomOrnamentDataUri }}" alt="">
    </section>
</body>
</html>
