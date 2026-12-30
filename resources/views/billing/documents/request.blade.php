<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <link rel="stylesheet" href="{{ $stylesheetDataUri }}">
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
