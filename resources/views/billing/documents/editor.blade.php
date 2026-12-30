<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <link rel="stylesheet" href="{{ $stylesheetDataUri }}">
</head>
<body>
    @php
        $pageCount = 2;
    @endphp
    @for ($page = 1; $page <= $pageCount; $page++)
        <section class="editor-page editor-page--{{ $document['page']['orientation'] }}">
            @foreach ($document['elements'] as $element)
                @if ((int) $element['page'] === $page)
                    @php
                        $position = 'left: '.$element['x'].'mm; top: '.$element['y'].'mm; width: '.$element['width'].'mm; height: '.$element['height'].'mm;';
                    @endphp
                    @if ($element['type'] === 'text')
                        @php
                            $style = $element['style'];
                            $textStyle = $position
                                .'font-family: '.$style['font_family'].';'
                                .'font-size: '.$style['font_size_pt'].'pt;'
                                .'color: '.$style['color'].';'
                                .'font-weight: '.($style['bold'] ? 'bold' : 'normal').';'
                                .'font-style: '.($style['italic'] ? 'italic' : 'normal').';'
                                .'text-decoration: '.($style['underline'] ? 'underline' : 'none').';'
                                .'text-align: '.$style['align'].';'
                                .'line-height: '.$style['line_height'].';'
                                .'letter-spacing: '.$style['letter_spacing_pt'].'pt;';
                        @endphp
                        <div class="editor-text" style="{{ $textStyle }}">{{ $element['content'] }}</div>
                    @elseif ($element['type'] === 'image')
                        <img
                            class="editor-image {{ $element['asset'] === 'oficio-watermark.png' ? 'watermark' : '' }}"
                            src="{{ $assets[$element['asset']] }}"
                            alt=""
                            style="{{ $position }}"
                        >
                    @elseif ($element['type'] === 'table')
                        @php
                            $style = $element['style'];
                            $columnWidthTotal = array_sum(array_column($element['columns'], 'width_mm'));
                            $headerCells = [];
                            foreach ($element['columns'] as $column) {
                                $headerGroup = trim((string) ($column['header_group'] ?? ''));
                                $headerLabel = $headerGroup !== '' ? $headerGroup : $column['label'];
                                $lastHeaderIndex = count($headerCells) - 1;
                                if ($headerGroup !== '' && $lastHeaderIndex >= 0 && $headerCells[$lastHeaderIndex]['group'] === $headerGroup) {
                                    $headerCells[$lastHeaderIndex]['colspan']++;
                                } else {
                                    $headerCells[] = [
                                        'label' => $headerLabel,
                                        'colspan' => 1,
                                        'group' => $headerGroup,
                                    ];
                                }
                            }
                            $tableStyle = $position
                                .'font-family: '.$style['font_family'].';'
                                .'font-size: '.$style['font_size_pt'].'pt;'
                                .'color: '.$style['color'].';'
                                .'border: '.$style['border_width_pt'].'pt solid '.$style['border_color'].';';
                        @endphp
                        <table class="editor-table {{ $element['id'] === 'vendor-summary' ? 'summary-table' : '' }}" style="{{ $tableStyle }}">
                            <colgroup>
                                @foreach ($element['columns'] as $column)
                                    <col style="width: {{ ($column['width_mm'] / $columnWidthTotal) * 100 }}%;">
                                @endforeach
                            </colgroup>
                            <thead>
                                <tr>
                                    @foreach ($headerCells as $headerCell)
                                        <th colspan="{{ $headerCell['colspan'] }}" style="background-color: {{ $style['header_background'] }}; border: {{ $style['border_width_pt'] }}pt solid {{ $style['border_color'] }};">{{ $headerCell['label'] }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($element['rows'] as $row)
                                    @php
                                        $isTotalRow = $row['id'] === 'general-total' || str_starts_with($row['id'], 'subtotal-');
                                        $totalLabelSpan = $isTotalRow ? max(1, count($row['cells']) - 2) : 1;
                                    @endphp
                                    <tr class="{{ $row['id'] === 'general-total' ? 'general-total' : (str_starts_with($row['id'], 'subtotal-') ? 'subtotal' : '') }}">
                                        @foreach ($row['cells'] as $cellIndex => $cell)
                                            @if (! $isTotalRow || $cellIndex === 0 || $cellIndex >= $totalLabelSpan)
                                                <td @if ($isTotalRow && $cellIndex === 0 && $totalLabelSpan > 1) colspan="{{ $totalLabelSpan }}" @endif style="border: {{ $style['border_width_pt'] }}pt solid {{ $style['border_color'] }};">{{ $cell }}</td>
                                            @endif
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                @endif
            @endforeach
        </section>
    @endfor
</body>
</html>
