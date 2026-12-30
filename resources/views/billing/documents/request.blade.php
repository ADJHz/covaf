<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            size: letter portrait;
            margin: 0.32in 0.35in;
        }

        * {
            box-sizing: border-box;
        }

        body {
            color: #111;
            font-family: "DejaVu Sans Mono", monospace;
            font-size: 7.3pt;
            margin: 0;
        }

        .logo {
            display: block;
            height: auto;
            margin: 0 auto 6px;
            width: 540px;
        }

        table {
            border-collapse: collapse;
            table-layout: fixed;
            width: 100%;
        }

        th,
        td {
            border: 0.6pt solid #222;
            padding: 3px 4px;
            vertical-align: middle;
        }

        .header {
            margin-bottom: 5px;
        }

        .header > tbody > tr > td:first-child {
            border: 0;
        }

        .organization {
            font-size: 7pt;
            font-weight: bold;
            line-height: 1.5;
            text-align: center;
        }

        .date-box {
            text-align: center;
            width: 29%;
        }

        .date-box th,
        .request-number th {
            font-size: 7pt;
            letter-spacing: 0.2px;
        }

        .request-number th {
            width: 20%;
        }

        .request-number td {
            width: 30%;
        }

        .date-value {
            font-weight: bold;
        }

        .document-title {
            font-size: 7.2pt;
            font-weight: bold;
            letter-spacing: 0.3px;
            padding: 5px 4px;
            text-align: center;
        }

        .request-number {
            margin-bottom: 5px;
        }

        .request-number td {
            text-align: center;
        }

        .label,
        th {
            font-size: 6.6pt;
            font-weight: bold;
            text-align: center;
            text-transform: uppercase;
        }

        .value {
            text-align: center;
        }

        .details,
        .vehicle,
        .budget,
        .service {
            margin-bottom: 6px;
        }

        .details .label {
            width: 20%;
        }

        .details .value {
            width: 30%;
        }

        .inventory {
            font-size: 6.6pt;
            line-height: 1.5;
            width: 19%;
        }

        .inventory-value {
            font-size: 9pt;
            font-weight: bold;
        }

        .serial {
            font-size: 7pt;
            word-break: break-all;
        }

        .budget-code {
            font-size: 6.5pt;
            text-align: left;
            word-break: break-all;
        }

        .cost-center {
            text-align: center;
        }

        .money {
            text-align: right;
            white-space: nowrap;
        }

        .service-description {
            height: 54px;
            line-height: 1.35;
            vertical-align: top;
        }

        .service-description .label {
            margin-bottom: 4px;
        }

        .service-meta .label {
            display: block;
            margin-bottom: 3px;
        }

        .service-meta td {
            height: 27px;
            text-align: center;
        }

        .provider {
            text-align: left;
        }

        .provider strong {
            display: inline-block;
            margin-right: 8px;
        }

        .prepared-by {
            font-size: 7.3pt;
            margin: 2px 0 7px;
            padding: 5px 4px;
        }

        .validation-title {
            font-size: 7.2pt;
            letter-spacing: 0.3px;
            padding: 4px;
        }

        .signature-space {
            height: 62px;
        }

        .signature-name {
            font-weight: bold;
            height: 19px;
            text-align: center;
        }

        .signature-role {
            font-size: 6pt;
            height: 25px;
            text-align: center;
        }

        .approval {
            margin-top: 7px;
            width: 58%;
        }

        .approval td {
            border: 0;
            padding: 3px 0;
        }

        .approval-label {
            font-weight: bold;
            width: 60px;
        }
    </style>
</head>
<body>
    <img class="logo" src="{{ $logoDataUri }}" alt="Gobierno del Estado de México y Secretaría de Seguridad">

    <table class="header">
        <tr>
            <td class="organization">
                DIRECCIÓN DE SERVICIOS GENERALES Y APOYO LOGÍSTICO<br>
                DEPARTAMENTO DE CONTROL VEHICULAR
            </td>
            <td class="date-box">
                <table>
                    <tr>
                        <th>Fecha de elaboración</th>
                    </tr>
                    <tr>
                        <td class="date-value">{{ $elaborationDate }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="request-number">
        <tr>
            <th class="document-title" colspan="4">Datos de reparación y mantenimiento de vehículos oficiales</th>
        </tr>
        <tr>
            <th>Tipo de reparación</th>
            <td class="value">{{ $workOrder->repair_type }}</td>
            <th>No. de solicitud</th>
            <td class="value">{{ $requestNumber }}</td>
        </tr>
        <tr>
            <th>No. de OT</th>
            <td class="value" colspan="3">{{ $workOrder->work_order_number }}</td>
        </tr>
        <tr>
            <th>Solicitante</th>
            <td colspan="3">{{ $record->applicant }}</td>
        </tr>
    </table>

    <table class="vehicle">
        <tr>
            <th class="inventory">No. de resguardo</th>
            <th>Placa</th>
            <th>Marca</th>
            <th>Línea</th>
            <th>Modelo</th>
        </tr>
        <tr>
            <td class="inventory-value value">{{ $workOrder->inventory_number }}</td>
            <td class="value">{{ $workOrder->license_plate }}</td>
            <td class="value">{{ $workOrder->make }}</td>
            <td class="value">{{ $workOrder->line }}</td>
            <td class="value">{{ $workOrder->model }}</td>
        </tr>
        <tr>
            <th>Serie</th>
            <td class="serial" colspan="2">{{ $workOrder->serial_number }}</td>
            <th>Cilindraje</th>
            <td class="value">{{ $workOrder->cylinders }}</td>
        </tr>
        <tr>
            <th>Kilometraje</th>
            <td class="value" colspan="4">{{ $record->manual_odometer ?: $workOrder->odometer }}</td>
        </tr>
    </table>

    <table class="budget">
        <tr>
            <th class="document-title" colspan="3">Afectación presupuestal</th>
        </tr>
        <tr>
            <th style="width: 42%;">Centro de costos</th>
            <th style="width: 43%;">Clave presupuestal</th>
            <th style="width: 15%;">Monto</th>
        </tr>
        <tr>
            <td class="cost-center" rowspan="2">{{ $workOrder->cost_center }}</td>
            <td class="budget-code">{{ $workOrder->repair_budget }}</td>
            <td class="money">{{ $repairAmount }}</td>
        </tr>
        <tr>
            <td class="budget-code">{{ $workOrder->verification_budget }}</td>
            <td class="money">{{ $verificationAmount }}</td>
        </tr>
    </table>

    <table class="service">
        <tr>
            <th class="document-title" colspan="2">Servicio solicitado</th>
        </tr>
        <tr>
            <td class="service-description" style="width: 72%;">
                <div class="label">Concepto y descripción detallada según factura No. {{ $record->invoice_number }}</div>
                {!! nl2br(e($serviceDescription)) !!}
            </td>
            <td class="service-meta" style="width: 28%;">
                <table>
                    <tr>
                        <td>
                            <span class="label">Fecha factura</span>
                            {{ $invoiceDate }}
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <span class="label">Importe total</span>
                            {{ $totalAmount }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td class="provider" colspan="2">
                <strong>Proveedor autorizado:</strong>
                {{ $authorizedProvider }}
            </td>
        </tr>
    </table>

    <table class="prepared-by">
        <tr>
            <td><strong>Elaboró:</strong> FERNANDA LILIAN RUIZ MARTÍNEZ</td>
        </tr>
    </table>

    <table>
        <tr>
            <th class="validation-title" colspan="2">Validación</th>
        </tr>
        <tr>
            <td class="signature-space"></td>
            <td class="signature-space"></td>
        </tr>
        <tr>
            <td class="signature-name">BYRON RUBÉN LÓPEZ PÉREZ</td>
            <td class="signature-name">LIC. GERMÁN ANTONIO RANGEL HERNÁNDEZ</td>
        </tr>
        <tr>
            <td class="signature-role">ENCARGADO DEL DEPARTAMENTO DE CONTROL VEHICULAR</td>
            <td class="signature-role">SUBDIRECTOR DE REGISTRO Y CONTROL DE ACTIVOS</td>
        </tr>
    </table>

    <table class="approval">
        <tr>
            <td class="approval-label">Revisó:</td>
            <td>{{ $record->reviewer_abbreviation }}</td>
        </tr>
        <tr>
            <td class="approval-label">Vo.Bo.:</td>
            <td>{{ $record->validated_by }}</td>
        </tr>
    </table>
</body>
</html>
