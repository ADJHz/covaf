<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <link rel="stylesheet" href="{{ $stylesheetDataUri }}">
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
