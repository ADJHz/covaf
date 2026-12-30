<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import '../../css/billing/oficio-visual-editor.css';

type TextStyle = {
    font_family: string;
    font_size_pt: number;
    color: string;
    bold: boolean;
    italic: boolean;
    underline: boolean;
    align: 'left' | 'center' | 'right' | 'justify';
    line_height: number;
    letter_spacing_pt: number;
};

type TableColumn = { id: string; label: string; width_mm: number; header_group: string | null };
type TableRow = { id: string; cells: string[] };
type TableHeaderGroup = {
    id: string;
    label: string;
    firstColumn: number;
    colspan: number;
    groupLabel: string | null;
};
type TableStyle = {
    font_family: string;
    font_size_pt: number;
    color: string;
    border_color: string;
    border_width_pt: number;
    header_background: string;
};

type TextElement = {
    id: string;
    type: 'text';
    page: 1 | 2;
    x: number;
    y: number;
    width: number;
    height: number;
    content: string;
    style: TextStyle;
};

type ImageElement = {
    id: string;
    type: 'image';
    page: 1 | 2;
    x: number;
    y: number;
    width: number;
    height: number;
    asset: 'escudos.png' | 'adorno1.png' | 'adorno2.png' | 'oficio-watermark.png';
};

type TableElement = {
    id: string;
    type: 'table';
    page: 1 | 2;
    x: number;
    y: number;
    width: number;
    height: number;
    columns: TableColumn[];
    rows: TableRow[];
    style: TableStyle;
};

type OficioElement = TextElement | ImageElement | TableElement;
type OficioDocument = {
    schema_version: 1;
    page: {
        width_mm: number;
        height_mm: number;
        orientation: 'portrait' | 'landscape';
        margins: { top: number; right: number; bottom: number; left: number };
    };
    elements: OficioElement[];
};
type ResizeHandle = 'n' | 'ne' | 'e' | 'se' | 's' | 'sw' | 'w' | 'nw';
type Gesture = {
    id: string;
    kind: 'move' | 'resize';
    handle?: ResizeHandle;
    pointerId: number;
    pointerX: number;
    pointerY: number;
    x: number;
    y: number;
    width: number;
    height: number;
};

const ASSETS = ['escudos.png', 'adorno1.png', 'adorno2.png', 'oficio-watermark.png'] as const;
const MAX_ELEMENTS = 100;
const MAX_TABLE_COLUMNS = 12;
const MAX_TABLE_ROWS = 201;
const PIXELS_PER_MM = 96 / 25.4;
const HISTORY_LIMIT = 50;
const DEFAULT_TEXT_STYLE: TextStyle = {
    font_family: 'Arial',
    font_size_pt: 11,
    color: '#202124',
    bold: false,
    italic: false,
    underline: false,
    align: 'left',
    line_height: 1.15,
    letter_spacing_pt: 0,
};
const DEFAULT_TABLE_STYLE: TableStyle = {
    font_family: 'Arial',
    font_size_pt: 9,
    color: '#202124',
    border_color: '#64748b',
    border_width_pt: 0.5,
    header_background: '#e9eef5',
};

const props = withDefaults(defineProps<{
    modelValue?: OficioDocument | null;
    saving?: boolean;
    isDirty?: boolean;
    saveStatus?: 'saved' | 'saving' | 'unsaved';
    saveError?: string;
}>(), {
    modelValue: null,
    saving: false,
    isDirty: false,
    saveStatus: 'saved',
    saveError: '',
});

const emit = defineEmits<{
    (event: 'update:modelValue', value: OficioDocument): void;
    (event: 'save', value: OficioDocument): void;
    (event: 'publish', value: OficioDocument): void;
    (event: 'close'): void;
}>();

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function finiteNumber(value: unknown, fallback: number, min = -1000, max = 1000): number {
    const number = typeof value === 'number' ? value : Number(value);
    return Number.isFinite(number) ? Math.min(max, Math.max(min, number)) : fallback;
}

function stringValue(value: unknown, fallback = ''): string {
    return typeof value === 'string' ? value : fallback;
}

function safeId(value: unknown, fallback: string): string {
    const id = stringValue(value).trim();
    return id.length > 0 && id.length <= 120 ? id : fallback;
}

function uniqueId(value: string, index: number, usedIds: Set<string>): string {
    let id = value;
    let suffix = index + 1;
    while (usedIds.has(id)) {
        id = `${value}-${suffix}`;
        suffix += 1;
    }
    usedIds.add(id);
    return id;
}

function makeId(prefix: string): string {
    if (typeof globalThis.crypto?.randomUUID === 'function') {
        return `${prefix}-${globalThis.crypto.randomUUID()}`;
    }

    return `${prefix}-${Date.now().toString(36)}-${(++idCounter).toString(36)}`;
}

let idCounter = 0;

function normalizeTextStyle(value: unknown): TextStyle {
    const source = isRecord(value) ? value : {};
    const align = source.align;

    return {
        font_family: stringValue(source.font_family, DEFAULT_TEXT_STYLE.font_family).slice(0, 100),
        font_size_pt: finiteNumber(source.font_size_pt, DEFAULT_TEXT_STYLE.font_size_pt, 4, 144),
        color: stringValue(source.color, DEFAULT_TEXT_STYLE.color).slice(0, 40),
        bold: source.bold === true,
        italic: source.italic === true,
        underline: source.underline === true,
        align: align === 'center' || align === 'right' || align === 'justify' ? align : 'left',
        line_height: finiteNumber(source.line_height, DEFAULT_TEXT_STYLE.line_height, 0.75, 3),
        letter_spacing_pt: finiteNumber(source.letter_spacing_pt, DEFAULT_TEXT_STYLE.letter_spacing_pt, -5, 20),
    };
}

function normalizeTableStyle(value: unknown): TableStyle {
    const source = isRecord(value) ? value : {};

    return {
        font_family: stringValue(source.font_family, DEFAULT_TABLE_STYLE.font_family).slice(0, 100),
        font_size_pt: finiteNumber(source.font_size_pt, DEFAULT_TABLE_STYLE.font_size_pt, 4, 144),
        color: stringValue(source.color, DEFAULT_TABLE_STYLE.color).slice(0, 40),
        border_color: stringValue(source.border_color, DEFAULT_TABLE_STYLE.border_color).slice(0, 40),
        border_width_pt: finiteNumber(source.border_width_pt, DEFAULT_TABLE_STYLE.border_width_pt, 0, 8),
        header_background: stringValue(source.header_background, DEFAULT_TABLE_STYLE.header_background).slice(0, 40),
    };
}

function normalizeElement(value: unknown, index: number): OficioElement | null {
    if (!isRecord(value) || (value.page !== 1 && value.page !== 2)) {
        return null;
    }

    const base = {
        id: safeId(value.id, `element-${index + 1}`),
        page: value.page,
        x: finiteNumber(value.x, 14),
        y: finiteNumber(value.y, 30),
        width: finiteNumber(value.width, 80, 1, 1000),
        height: finiteNumber(value.height, 12, 1, 1000),
    };

    if (value.type === 'text') {
        return {
            ...base,
            type: 'text',
            content: stringValue(value.content),
            style: normalizeTextStyle(value.style),
        };
    }

    if (value.type === 'image' && ASSETS.includes(value.asset as (typeof ASSETS)[number])) {
        return {
            ...base,
            type: 'image',
            asset: value.asset as ImageElement['asset'],
        };
    }

    if (value.type === 'table') {
        const columnIds = new Set<string>();
        const rawColumns = Array.isArray(value.columns) ? value.columns : [];
        const columns: TableColumn[] = rawColumns.slice(0, MAX_TABLE_COLUMNS).map((column, columnIndex) => {
            const source = isRecord(column) ? column : {};
            return {
                id: uniqueId(safeId(source.id, `column-${columnIndex + 1}`), columnIndex, columnIds),
                label: stringValue(source.label, `Columna ${columnIndex + 1}`).slice(0, 120),
                width_mm: finiteNumber(source.width_mm, 30, 1, 500),
                header_group: stringValue(source.header_group).trim().slice(0, 120) || null,
            };
        });

        if (columns.length === 0) {
            columns.push({ id: 'column-1', label: 'Columna 1', width_mm: 30, header_group: null });
        }

        const rowIds = new Set<string>();
        const rawRows = Array.isArray(value.rows) ? value.rows : [];
        const rows: TableRow[] = rawRows.slice(0, MAX_TABLE_ROWS).map((row, rowIndex) => {
            const source = isRecord(row) ? row : {};
            const cells = Array.isArray(source.cells) ? source.cells : [];
            return {
                id: uniqueId(safeId(source.id, `row-${rowIndex + 1}`), rowIndex, rowIds),
                cells: columns.map((_, columnIndex) => stringValue(cells[columnIndex])),
            };
        });

        if (rows.length === 0) {
            rows.push({ id: 'row-1', cells: columns.map(() => '') });
        }

        return {
            ...base,
            type: 'table',
            columns,
            rows,
            style: normalizeTableStyle(value.style),
        };
    }

    return null;
}

function normalizeDocument(value: unknown): OficioDocument {
    const source = isRecord(value) ? value : {};
    const sourcePage = isRecord(source.page) ? source.page : {};
    const sourceMargins = isRecord(sourcePage.margins) ? sourcePage.margins : {};
    const orientation = sourcePage.orientation === 'landscape' ? 'landscape' : 'portrait';
    const defaultWidth = orientation === 'portrait' ? 215.9 : 279.4;
    const defaultHeight = orientation === 'portrait' ? 279.4 : 215.9;
    const elementIds = new Set<string>();
    const elements = Array.isArray(source.elements)
        ? source.elements.slice(0, MAX_ELEMENTS)
            .map(normalizeElement)
            .filter((element): element is OficioElement => element !== null)
            .map((element, index) => {
                element.id = uniqueId(element.id, index, elementIds);
                return element;
            })
        : [];

    return {
        schema_version: 1,
        page: {
            width_mm: finiteNumber(sourcePage.width_mm, defaultWidth, 50, 1000),
            height_mm: finiteNumber(sourcePage.height_mm, defaultHeight, 50, 1000),
            orientation,
            margins: {
                top: finiteNumber(sourceMargins.top, 10, 0, 100),
                right: finiteNumber(sourceMargins.right, 14, 0, 100),
                bottom: finiteNumber(sourceMargins.bottom, 14, 0, 100),
                left: finiteNumber(sourceMargins.left, 14, 0, 100),
            },
        },
        elements,
    };
}

function cloneDocument(document: OficioDocument): OficioDocument {
    return JSON.parse(JSON.stringify(document)) as OficioDocument;
}

const documentModel = ref<OficioDocument>(normalizeDocument(props.modelValue));
const selectedElementId = ref<string | null>(null);
const activePage = ref<1 | 2>(1);
const viewMode = ref<'one' | 'two'>('two');
const zoom = ref(0.7);
const imageAsset = ref<ImageElement['asset']>('escudos.png');
const localDirty = ref(false);
const undoStack = ref<OficioDocument[]>([]);
const redoStack = ref<OficioDocument[]>([]);
const textSessionOpen = ref(false);
const activeGesture = ref<Gesture | null>(null);

const selectedElement = computed(() => documentModel.value.elements.find(
    (element) => element.id === selectedElementId.value,
) ?? null);
const visiblePages = computed<readonly (1 | 2)[]>(() => (
    viewMode.value === 'two' ? [1, 2] : [activePage.value]
));
const statusLabel = computed(() => {
    if (props.saving || props.saveStatus === 'saving') {
        return 'Guardando…';
    }

    if (localDirty.value || props.isDirty || props.saveStatus === 'unsaved') {
        return 'Cambios sin guardar';
    }

    return 'Guardado';
});
const statusClass = computed(() => (
    statusLabel.value === 'Guardado'
        ? 'oficio-status--saved'
        : statusLabel.value === 'Guardando…'
            ? 'oficio-status--saving'
            : 'oficio-status--dirty'
));
const resizeHandles: ResizeHandle[] = ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'];
const fontFamilies = ['DejaVu Sans', 'Arial', 'Helvetica', 'Times New Roman', 'Courier New', 'Georgia', 'Verdana', 'Tahoma', 'Calibri'];

watch(() => props.modelValue, (value) => {
    const incoming = normalizeDocument(value);
    if (JSON.stringify(incoming) !== JSON.stringify(documentModel.value)) {
        documentModel.value = incoming;
        selectedElementId.value = incoming.elements.some((element) => element.id === selectedElementId.value)
            ? selectedElementId.value
            : null;
        localDirty.value = false;
        undoStack.value = [];
        redoStack.value = [];
    } else if (!props.isDirty && !props.saving && props.saveStatus === 'saved') {
        localDirty.value = false;
    }
}, { deep: true });

watch(() => [props.isDirty, props.saving, props.saveStatus], ([dirty, saving, status]) => {
    if (!dirty && !saving && status === 'saved') {
        localDirty.value = false;
    }
});

function pushUndoSnapshot(): void {
    undoStack.value.push(cloneDocument(documentModel.value));
    if (undoStack.value.length > HISTORY_LIMIT) {
        undoStack.value.shift();
    }
    redoStack.value = [];
}

function publishModel(): void {
    localDirty.value = true;
    emit('update:modelValue', cloneDocument(documentModel.value));
}

function changeDocument(mutator: (document: OficioDocument) => void, recordHistory = true): void {
    if (recordHistory) {
        pushUndoSnapshot();
    }

    mutator(documentModel.value);
    publishModel();
}

function editElement(id: string, mutator: (element: OficioElement) => void): void {
    changeDocument((document) => {
        const element = document.elements.find((candidate) => candidate.id === id);
        if (element) {
            mutator(element);
        }
    });
}

function safeEventElement(event: Event): HTMLElement | null {
    return event.target instanceof HTMLElement ? event.target : null;
}

function inputNumber(event: Event): number | null {
    const target = safeEventElement(event);
    if (!(target instanceof HTMLInputElement)) {
        return null;
    }

    const value = Number(target.value);
    return Number.isFinite(value) ? value : null;
}

function inputString(event: Event): string | null {
    const target = safeEventElement(event);
    return target instanceof HTMLInputElement || target instanceof HTMLSelectElement
        ? target.value
        : null;
}

function beginTextSession(event: FocusEvent, id: string): void {
    const target = safeEventElement(event);
    if (!target || !target.isContentEditable) {
        return;
    }

    selectedElementId.value = id;
    const element = documentModel.value.elements.find((candidate) => candidate.id === id);
    if (element) {
        activePage.value = element.page;
    }

    if (!textSessionOpen.value) {
        pushUndoSnapshot();
        textSessionOpen.value = true;
    }
}

function finishTextSession(): void {
    textSessionOpen.value = false;
}

function updateTextContent(event: Event, id: string): void {
    const target = safeEventElement(event);
    if (!target || !target.isContentEditable) {
        return;
    }

    const element = documentModel.value.elements.find(
        (candidate): candidate is TextElement => candidate.id === id && candidate.type === 'text',
    );
    if (element) {
        element.content = target.textContent ?? '';
        publishModel();
    }
}

function updateTableCell(event: Event, id: string, rowIndex: number, columnIndex: number): void {
    const target = safeEventElement(event);
    if (!target || !target.isContentEditable) {
        return;
    }

    const element = documentModel.value.elements.find(
        (candidate): candidate is TableElement => candidate.id === id && candidate.type === 'table',
    );
    const row = element?.rows[rowIndex];
    if (row && columnIndex >= 0 && columnIndex < element.columns.length) {
        row.cells[columnIndex] = target.textContent ?? '';
        publishModel();
    }
}

function selectElement(id: string): void {
    selectedElementId.value = id;
    const element = documentModel.value.elements.find((candidate) => candidate.id === id);
    if (element) {
        activePage.value = element.page;
    }
}

function startElementDrag(event: PointerEvent, element: OficioElement): void {
    selectElement(element.id);
    if (event.button !== 0) {
        return;
    }

    const target = safeEventElement(event);
    if (!target || target.closest('[contenteditable="plaintext-only"]') || target.closest('.oficio-resize-handle')) {
        return;
    }

    event.preventDefault();
    pushUndoSnapshot();
    activeGesture.value = {
        id: element.id,
        kind: 'move',
        pointerId: event.pointerId,
        pointerX: event.clientX,
        pointerY: event.clientY,
        x: element.x,
        y: element.y,
        width: element.width,
        height: element.height,
    };
}

function startResize(event: PointerEvent, element: OficioElement, handle: ResizeHandle): void {
    if (event.button !== 0) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();
    selectElement(element.id);
    pushUndoSnapshot();
    activeGesture.value = {
        id: element.id,
        kind: 'resize',
        handle,
        pointerId: event.pointerId,
        pointerX: event.clientX,
        pointerY: event.clientY,
        x: element.x,
        y: element.y,
        width: element.width,
        height: element.height,
    };
}

function startMoveHandle(event: PointerEvent, element: OficioElement): void {
    event.stopPropagation();
    if (event.button !== 0) {
        return;
    }

    event.preventDefault();
    selectElement(element.id);
    pushUndoSnapshot();
    activeGesture.value = {
        id: element.id,
        kind: 'move',
        pointerId: event.pointerId,
        pointerX: event.clientX,
        pointerY: event.clientY,
        x: element.x,
        y: element.y,
        width: element.width,
        height: element.height,
    };
}

function handlePointerMove(event: PointerEvent): void {
    const gesture = activeGesture.value;
    if (!gesture || gesture.pointerId !== event.pointerId) {
        return;
    }

    const deltaX = finiteNumber((event.clientX - gesture.pointerX) / (PIXELS_PER_MM * zoom.value), 0, -2000, 2000);
    const deltaY = finiteNumber((event.clientY - gesture.pointerY) / (PIXELS_PER_MM * zoom.value), 0, -2000, 2000);

    editElement(gesture.id, (element) => {
        if (gesture.kind === 'move') {
            element.x = finiteNumber(gesture.x + deltaX, gesture.x, -1000, 1000);
            element.y = finiteNumber(gesture.y + deltaY, gesture.y, -1000, 1000);
            return;
        }

        const handle = gesture.handle;
        if (!handle) {
            return;
        }

        const moveWest = handle.includes('w');
        const moveEast = handle.includes('e');
        const moveNorth = handle.includes('n');
        const moveSouth = handle.includes('s');
        let nextX = gesture.x;
        let nextY = gesture.y;
        let nextWidth = gesture.width;
        let nextHeight = gesture.height;

        if (moveEast) {
            nextWidth = finiteNumber(gesture.width + deltaX, gesture.width, 1, 1000);
        } else if (moveWest) {
            nextWidth = finiteNumber(gesture.width - deltaX, gesture.width, 1, 1000);
            nextX = gesture.x + gesture.width - nextWidth;
        }

        if (moveSouth) {
            nextHeight = finiteNumber(gesture.height + deltaY, gesture.height, 1, 1000);
        } else if (moveNorth) {
            nextHeight = finiteNumber(gesture.height - deltaY, gesture.height, 1, 1000);
            nextY = gesture.y + gesture.height - nextHeight;
        }

        element.x = finiteNumber(nextX, gesture.x, -1000, 1000);
        element.y = finiteNumber(nextY, gesture.y, -1000, 1000);
        element.width = nextWidth;
        element.height = nextHeight;
    }, false);
}

function handlePointerUp(event: PointerEvent): void {
    if (activeGesture.value?.pointerId === event.pointerId) {
        activeGesture.value = null;
    }
}

onMounted(() => {
    document.addEventListener('pointermove', handlePointerMove);
    document.addEventListener('pointerup', handlePointerUp);
    document.addEventListener('pointercancel', handlePointerUp);
});

onBeforeUnmount(() => {
    document.removeEventListener('pointermove', handlePointerMove);
    document.removeEventListener('pointerup', handlePointerUp);
    document.removeEventListener('pointercancel', handlePointerUp);
});

function pageSizeStyle(): Record<string, string> {
    return {
        width: `${documentModel.value.page.width_mm * PIXELS_PER_MM * zoom.value}px`,
        height: `${documentModel.value.page.height_mm * PIXELS_PER_MM * zoom.value}px`,
    };
}

function elementStyle(element: OficioElement): Record<string, string> {
    return {
        left: `${element.x * PIXELS_PER_MM * zoom.value}px`,
        top: `${element.y * PIXELS_PER_MM * zoom.value}px`,
        width: `${element.width * PIXELS_PER_MM * zoom.value}px`,
        height: `${element.height * PIXELS_PER_MM * zoom.value}px`,
    };
}

function contentStyle(element: TextElement): Record<string, string> {
    return {
        fontFamily: element.style.font_family,
        fontSize: `${element.style.font_size_pt * zoom.value}pt`,
        color: element.style.color,
        fontWeight: element.style.bold ? '700' : '400',
        fontStyle: element.style.italic ? 'italic' : 'normal',
        textDecoration: element.style.underline ? 'underline' : 'none',
        textAlign: element.style.align,
        lineHeight: String(element.style.line_height),
        letterSpacing: `${element.style.letter_spacing_pt * zoom.value}pt`,
    };
}

function tableStyle(element: TableElement): Record<string, string> {
    return {
        fontFamily: element.style.font_family,
        fontSize: `${element.style.font_size_pt * zoom.value}pt`,
        color: element.style.color,
        borderColor: element.style.border_color,
        borderWidth: `${element.style.border_width_pt * zoom.value}pt`,
    };
}

function columnWidth(element: TableElement, width: number): string {
    const total = element.columns.reduce((sum, column) => sum + column.width_mm, 0);
    return `${total > 0 ? (width / total) * 100 : 100 / element.columns.length}%`;
}

function isTotalRow(row: TableRow): boolean {
    return row.id === 'general-total' || row.id.startsWith('subtotal-');
}

function tableHeaders(element: TableElement): TableHeaderGroup[] {
    return element.columns.reduce<TableHeaderGroup[]>((groups, column, index) => {
        const groupLabel = column.header_group?.trim() || null;
        const lastGroup = groups[groups.length - 1];

        if (groupLabel && lastGroup?.groupLabel === groupLabel) {
            lastGroup.colspan += 1;
        } else {
            groups.push({
                id: groupLabel ? `group-${index}-${groupLabel}` : column.id,
                label: groupLabel ?? column.label,
                firstColumn: index,
                colspan: 1,
                groupLabel,
            });
        }

        return groups;
    }, []);
}

function isOverflowing(element: OficioElement): boolean {
    const { width_mm: pageWidth, height_mm: pageHeight } = documentModel.value.page;
    return element.x < 0 || element.y < 0
        || element.x + element.width > pageWidth
        || element.y + element.height > pageHeight;
}

function setElementNumber(event: Event, id: string, field: 'x' | 'y' | 'width' | 'height'): void {
    const value = inputNumber(event);
    if (value === null) {
        return;
    }

    const bounds: Record<typeof field, [number, number]> = {
        x: [-1000, 1000],
        y: [-1000, 1000],
        width: [1, 1000],
        height: [1, 1000],
    };
    editElement(id, (element) => {
        element[field] = finiteNumber(value, element[field], ...bounds[field]);
    });
}

function setElementPage(event: Event, id: string): void {
    const value = inputString(event);
    if (value !== '1' && value !== '2') {
        return;
    }

    const page: 1 | 2 = value === '1' ? 1 : 2;
    editElement(id, (element) => {
        element.page = page;
    });
    activePage.value = page;
}

function setTextStyle(event: Event, field: keyof TextStyle): void {
    const element = selectedElement.value;
    if (!element || element.type !== 'text') {
        return;
    }

    const target = safeEventElement(event);
    if (!target) {
        return;
    }

    editElement(element.id, (selected) => {
        if (selected.type !== 'text') {
            return;
        }

        if (field === 'bold' || field === 'italic' || field === 'underline') {
            if (target instanceof HTMLInputElement) {
                selected.style[field] = target.checked;
            }
        } else if (field === 'font_size_pt' || field === 'line_height' || field === 'letter_spacing_pt') {
            if (target instanceof HTMLInputElement) {
                const value = Number(target.value);
                if (Number.isFinite(value)) {
                    const bounds: Record<'font_size_pt' | 'line_height' | 'letter_spacing_pt', [number, number]> = {
                        font_size_pt: [4, 144],
                        line_height: [0.75, 3],
                        letter_spacing_pt: [-5, 20],
                    };
                    selected.style[field] = finiteNumber(value, selected.style[field], ...bounds[field]);
                }
            }
        } else if (field === 'align') {
            if (target instanceof HTMLSelectElement) {
                const value = target.value;
                if (value === 'left' || value === 'center' || value === 'right' || value === 'justify') {
                    selected.style.align = value;
                }
            }
        } else if (field === 'font_family' || field === 'color') {
            const value = inputString(event);
            if (value !== null) {
                selected.style[field] = value.slice(0, 100);
            }
        }
    });
}

function setTableStyle(event: Event, field: keyof TableStyle): void {
    const element = selectedElement.value;
    if (!element || element.type !== 'table') {
        return;
    }

    const target = safeEventElement(event);
    if (!target) {
        return;
    }

    editElement(element.id, (selected) => {
        if (selected.type !== 'table') {
            return;
        }

        if (field === 'font_size_pt' || field === 'border_width_pt') {
            if (target instanceof HTMLInputElement) {
                const value = Number(target.value);
                if (Number.isFinite(value)) {
                    selected.style[field] = finiteNumber(value, selected.style[field], field === 'font_size_pt' ? 4 : 0, field === 'font_size_pt' ? 144 : 8);
                }
            }
            return;
        }

        const value = inputString(event);
        if (value !== null) {
            selected.style[field] = value.slice(0, 100);
        }
    });
}

function updateMargin(event: Event, side: 'top' | 'right' | 'bottom' | 'left'): void {
    const value = inputNumber(event);
    if (value === null) {
        return;
    }

    changeDocument((document) => {
        document.page.margins[side] = finiteNumber(value, document.page.margins[side], 0, 100);
    });
}

function changeOrientation(event: Event): void {
    const value = inputString(event);
    if (value !== 'portrait' && value !== 'landscape') {
        return;
    }

    changeDocument((document) => {
        document.page.orientation = value;
        document.page.width_mm = value === 'portrait' ? 215.9 : 279.4;
        document.page.height_mm = value === 'portrait' ? 279.4 : 215.9;
    });
}

function addText(): void {
    if (documentModel.value.elements.length >= MAX_ELEMENTS) {
        return;
    }

    const element: TextElement = {
        id: makeId('text'),
        type: 'text',
        page: activePage.value,
        x: documentModel.value.page.margins.left,
        y: documentModel.value.page.margins.top + 10,
        width: 100,
        height: 12,
        content: 'Escriba aquí…',
        style: { ...DEFAULT_TEXT_STYLE },
    };
    changeDocument((document) => document.elements.push(element));
    selectElement(element.id);
}

function addImage(): void {
    if (documentModel.value.elements.length >= MAX_ELEMENTS) {
        return;
    }

    const element: ImageElement = {
        id: makeId('image'),
        type: 'image',
        page: activePage.value,
        x: documentModel.value.page.margins.left,
        y: documentModel.value.page.margins.top,
        width: 30,
        height: 20,
        asset: imageAsset.value,
    };
    changeDocument((document) => document.elements.push(element));
    selectElement(element.id);
}

function addTable(): void {
    if (documentModel.value.elements.length >= MAX_ELEMENTS) {
        return;
    }

    const element: TableElement = {
        id: makeId('table'),
        type: 'table',
        page: activePage.value,
        x: documentModel.value.page.margins.left,
        y: documentModel.value.page.margins.top + 20,
        width: 150,
        height: 42,
        columns: [
            { id: makeId('column'), label: 'Concepto', width_mm: 50 },
            { id: makeId('column'), label: 'Cantidad', width_mm: 30 },
            { id: makeId('column'), label: 'Importe', width_mm: 35 },
        ],
        rows: [{ id: makeId('row'), cells: ['', '', ''] }],
        style: { ...DEFAULT_TABLE_STYLE },
    };
    changeDocument((document) => document.elements.push(element));
    selectElement(element.id);
}

function removeSelected(): void {
    if (!selectedElementId.value) {
        return;
    }

    const id = selectedElementId.value;
    changeDocument((document) => {
        document.elements = document.elements.filter((element) => element.id !== id);
    });
    selectedElementId.value = null;
}

function addTableRow(): void {
    const element = selectedElement.value;
    if (!element || element.type !== 'table' || element.rows.length >= MAX_TABLE_ROWS) {
        return;
    }

    editElement(element.id, (selected) => {
        if (selected.type === 'table') {
            selected.rows.push({ id: makeId('row'), cells: selected.columns.map(() => '') });
        }
    });
}

function removeTableRow(): void {
    const element = selectedElement.value;
    if (!element || element.type !== 'table' || element.rows.length <= 1) {
        return;
    }

    editElement(element.id, (selected) => {
        if (selected.type === 'table' && selected.rows.length > 1) {
            selected.rows.pop();
        }
    });
}

function addTableColumn(): void {
    const element = selectedElement.value;
    if (!element || element.type !== 'table' || element.columns.length >= MAX_TABLE_COLUMNS) {
        return;
    }

    editElement(element.id, (selected) => {
        if (selected.type !== 'table' || selected.columns.length >= MAX_TABLE_COLUMNS) {
            return;
        }

        selected.columns.push({
            id: makeId('column'),
            label: `Columna ${selected.columns.length + 1}`,
            width_mm: 30,
            header_group: null,
        });
        selected.rows.forEach((row) => row.cells.push(''));
    });
}

function removeTableColumn(): void {
    const element = selectedElement.value;
    if (!element || element.type !== 'table' || element.columns.length <= 1) {
        return;
    }

    editElement(element.id, (selected) => {
        if (selected.type !== 'table' || selected.columns.length <= 1) {
            return;
        }

        selected.columns.pop();
        selected.rows.forEach((row) => row.cells.pop());
    });
}

function updateTableHeader(event: Event, id: string, header: TableHeaderGroup): void {
    const target = safeEventElement(event);
    if (!target?.isContentEditable) {
        return;
    }
    const value = (target.textContent ?? '').slice(0, 120);

    editElement(id, (selected) => {
        if (selected.type !== 'table') {
            return;
        }

        if (header.groupLabel) {
            for (let index = header.firstColumn; index < header.firstColumn + header.colspan; index++) {
                if (selected.columns[index]) {
                    selected.columns[index].header_group = value || null;
                }
            }
        } else if (selected.columns[header.firstColumn]) {
            selected.columns[header.firstColumn].label = value;
        }
    });
}

function undo(): void {
    const previous = undoStack.value.pop();
    if (!previous) {
        return;
    }

    redoStack.value.push(cloneDocument(documentModel.value));
    documentModel.value = previous;
    publishModel();
}

function redo(): void {
    const next = redoStack.value.pop();
    if (!next) {
        return;
    }

    undoStack.value.push(cloneDocument(documentModel.value));
    documentModel.value = next;
    publishModel();
}

function setZoom(value: number): void {
    zoom.value = Math.min(1.4, Math.max(0.4, value));
}

function saveDocument(): void {
    emit('save', cloneDocument(documentModel.value));
}

function publishDocument(): void {
    emit('publish', cloneDocument(documentModel.value));
}

function selectElementByKeyboard(event: KeyboardEvent, element: OficioElement): void {
    const target = safeEventElement(event);
    if (target?.closest('[contenteditable="plaintext-only"]')) {
        return;
    }

    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        selectElement(element.id);
    }
}

const vTextContent = {
    mounted(element: HTMLElement, binding: { value: string }) {
        element.textContent = binding.value;
    },
    updated(element: HTMLElement, binding: { value: string }) {
        if (document.activeElement !== element && element.textContent !== binding.value) {
            element.textContent = binding.value;
        }
    },
};
</script>

<template>
    <section class="oficio-editor overflow-hidden rounded-xl border border-slate-200 bg-white text-slate-800 shadow-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
        <header class="oficio-toolbar flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-700">
            <div class="flex flex-wrap items-center gap-2">
                <div class="flex items-center gap-1 border-r border-slate-200 pr-3 dark:border-slate-700">
                    <button type="button" class="oficio-tool-button" aria-label="Deshacer" title="Deshacer" :disabled="undoStack.length === 0" @click="undo">↶</button>
                    <button type="button" class="oficio-tool-button" aria-label="Rehacer" title="Rehacer" :disabled="redoStack.length === 0" @click="redo">↷</button>
                </div>
                <button type="button" class="oficio-action-button" :disabled="documentModel.elements.length >= MAX_ELEMENTS" @click="addText">＋ Texto</button>
                <label class="sr-only" for="oficio-image-asset">Imagen para insertar</label>
                <select id="oficio-image-asset" v-model="imageAsset" class="oficio-toolbar-select">
                    <option v-for="asset in ASSETS" :key="asset" :value="asset">{{ asset }}</option>
                </select>
                <button type="button" class="oficio-action-button" :disabled="documentModel.elements.length >= MAX_ELEMENTS" @click="addImage">＋ Imagen</button>
                <button type="button" class="oficio-action-button" :disabled="documentModel.elements.length >= MAX_ELEMENTS" @click="addTable">＋ Tabla</button>
                <button type="button" class="oficio-tool-button oficio-delete-button" aria-label="Eliminar elemento seleccionado" title="Eliminar elemento seleccionado" :disabled="!selectedElement" @click="removeSelected">⌫</button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="flex items-center gap-1 rounded-lg border border-slate-200 p-1 dark:border-slate-700" aria-label="Vista de página">
                    <button type="button" class="oficio-view-button" :class="{ 'is-active': viewMode === 'one' }" :aria-pressed="viewMode === 'one'" @click="viewMode = 'one'">Una página</button>
                    <button type="button" class="oficio-view-button" :class="{ 'is-active': viewMode === 'two' }" :aria-pressed="viewMode === 'two'" @click="viewMode = 'two'">Dos páginas</button>
                </div>
                <div class="flex items-center gap-1" aria-label="Zoom">
                    <button type="button" class="oficio-tool-button" aria-label="Alejar" title="Alejar" @click="setZoom(zoom - 0.1)">−</button>
                    <span class="w-12 text-center text-xs tabular-nums">{{ Math.round(zoom * 100) }}%</span>
                    <button type="button" class="oficio-tool-button" aria-label="Acercar" title="Acercar" @click="setZoom(zoom + 0.1)">＋</button>
                </div>
                <span class="oficio-status" :class="statusClass" role="status" aria-live="polite">
                    <span class="oficio-status-dot" aria-hidden="true"></span>{{ statusLabel }}
                </span>
                <button type="button" class="oficio-action-button" @click="saveDocument">Guardar</button>
                <button type="button" class="oficio-publish-button" @click="publishDocument">Publicar</button>
                <button type="button" class="oficio-tool-button" aria-label="Cerrar editor" title="Cerrar editor" @click="emit('close')">×</button>
            </div>
            <p v-if="saveError" class="w-full rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200" role="alert">
                {{ saveError }}
            </p>
        </header>

        <div class="oficio-workspace grid lg:grid-cols-[minmax(0,1fr)_300px]">
            <main class="oficio-canvas min-w-0 overflow-auto bg-slate-100 p-4 dark:bg-slate-950 sm:p-6" aria-label="Documento OFICIO">
                <div class="oficio-page-row flex min-h-full flex-col items-center justify-start gap-6">
                    <div v-for="pageNumber in visiblePages" :key="`page-${pageNumber}`" class="oficio-page-column shrink-0">
                        <div class="mb-2 flex items-center justify-between px-1 text-xs font-medium text-slate-500 dark:text-slate-400">
                            <span>Página {{ pageNumber }}</span>
                            <button v-if="viewMode === 'two'" type="button" class="rounded px-2 py-1 hover:bg-slate-200 dark:hover:bg-slate-800" @click="activePage = pageNumber">Seleccionar</button>
                        </div>
                        <div class="oficio-paper relative bg-white text-slate-900 shadow-xl" :style="pageSizeStyle()" @pointerdown.self="selectedElementId = null">
                            <div
                                class="oficio-margin-guide pointer-events-none absolute border border-dashed border-slate-300/70"
                                :style="{
                                    top: `${documentModel.page.margins.top * PIXELS_PER_MM * zoom}px`,
                                    right: `${documentModel.page.margins.right * PIXELS_PER_MM * zoom}px`,
                                    bottom: `${documentModel.page.margins.bottom * PIXELS_PER_MM * zoom}px`,
                                    left: `${documentModel.page.margins.left * PIXELS_PER_MM * zoom}px`,
                                }"
                                aria-hidden="true"
                            ></div>

                            <template v-for="element in documentModel.elements.filter((item) => item.page === pageNumber)" :key="element.id">
                                <div
                                    v-if="element.type === 'text'"
                                    class="oficio-element oficio-text-element absolute"
                                    :class="{ 'is-selected': selectedElementId === element.id, 'is-overflowing': isOverflowing(element) }"
                                    :style="elementStyle(element)"
                                    tabindex="0"
                                    role="group"
                                    :aria-label="`Texto, página ${element.page}`"
                                    @pointerdown="startElementDrag($event, element)"
                                    @keydown="selectElementByKeyboard($event, element)"
                                >
                                    <div
                                        v-text-content="element.content"
                                        class="oficio-editable-text h-full w-full overflow-hidden outline-none"
                                        :style="contentStyle(element)"
                                        contenteditable="plaintext-only"
                                        role="textbox"
                                        aria-multiline="true"
                                        :aria-label="`Texto editable, página ${element.page}`"
                                        spellcheck="false"
                                        @focus="beginTextSession($event, element.id)"
                                        @blur="finishTextSession"
                                        @input="updateTextContent($event, element.id)"
                                    ></div>
                                    <button
                                        v-if="selectedElementId === element.id"
                                        type="button"
                                        class="oficio-drag-handle"
                                        aria-label="Mover elemento de texto"
                                        title="Arrastrar para mover"
                                        @pointerdown.stop="startMoveHandle($event, element)"
                                    >⠿</button>
                                    <span v-if="isOverflowing(element)" class="oficio-overflow-tag">Fuera de página</span>
                                    <button
                                        v-for="handle in selectedElementId === element.id ? resizeHandles : []"
                                        :key="handle"
                                        type="button"
                                        class="oficio-resize-handle"
                                        :class="`handle-${handle}`"
                                        :aria-label="`Cambiar tamaño ${handle}`"
                                        @pointerdown.stop="startResize($event, element, handle)"
                                    ></button>
                                </div>

                                <div
                                    v-else-if="element.type === 'image'"
                                    class="oficio-element oficio-image-element absolute"
                                    :class="{
                                        'is-selected': selectedElementId === element.id,
                                        'is-overflowing': isOverflowing(element),
                                        'oficio-watermark-element': element.asset === 'oficio-watermark.png',
                                    }"
                                    :style="elementStyle(element)"
                                    tabindex="0"
                                    role="group"
                                    :aria-label="`Imagen ${element.asset}, página ${element.page}`"
                                    @pointerdown="startElementDrag($event, element)"
                                    @keydown="selectElementByKeyboard($event, element)"
                                >
                                    <img :src="`/${element.asset}`" :alt="element.asset" class="h-full w-full object-contain" :class="{ 'opacity-10': element.asset === 'oficio-watermark.png' }" draggable="false">
                                    <button
                                        v-if="selectedElementId === element.id"
                                        type="button"
                                        class="oficio-drag-handle"
                                        :aria-label="`Mover imagen ${element.asset}`"
                                        title="Arrastrar para mover"
                                        @pointerdown.stop="startMoveHandle($event, element)"
                                    >⠿</button>
                                    <span v-if="isOverflowing(element)" class="oficio-overflow-tag">Fuera de página</span>
                                    <button
                                        v-for="handle in selectedElementId === element.id ? resizeHandles : []"
                                        :key="handle"
                                        type="button"
                                        class="oficio-resize-handle"
                                        :class="`handle-${handle}`"
                                        :aria-label="`Cambiar tamaño ${handle}`"
                                        @pointerdown.stop="startResize($event, element, handle)"
                                    ></button>
                                </div>

                                <div
                                    v-else
                                    class="oficio-element oficio-table-element absolute"
                                    :class="{ 'is-selected': selectedElementId === element.id, 'is-overflowing': isOverflowing(element) }"
                                    :style="elementStyle(element)"
                                    tabindex="0"
                                    role="group"
                                    :aria-label="`Tabla, página ${element.page}`"
                                    @pointerdown="startElementDrag($event, element)"
                                    @keydown="selectElementByKeyboard($event, element)"
                                >
                                    <table class="h-full w-full table-fixed border-collapse" :class="{ 'oficio-summary-table': element.id === 'vendor-summary' }" :style="tableStyle(element)">
                                        <colgroup>
                                            <col v-for="column in element.columns" :key="column.id" :style="{ width: columnWidth(element, column.width_mm) }">
                                        </colgroup>
                                        <thead>
                                            <tr>
                                                <th
                                                    v-for="header in tableHeaders(element)"
                                                    :key="header.id"
                                                    :colspan="header.colspan"
                                                    class="border px-1 py-0.5 text-center font-semibold"
                                                    :style="{ backgroundColor: element.style.header_background, borderColor: element.style.border_color, borderWidth: `${element.style.border_width_pt * zoom}pt` }"
                                                >
                                                    <span
                                                        v-text-content="header.label"
                                                        class="oficio-table-editable"
                                                        contenteditable="plaintext-only"
                                                        role="textbox"
                                                        :aria-label="`Encabezado ${header.label}`"
                                                        spellcheck="false"
                                                        @focus="beginTextSession($event, element.id)"
                                                        @blur="finishTextSession"
                                                        @input="updateTableHeader($event, element.id, header)"
                                                    ></span>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="(row, rowIndex) in element.rows"
                                                :key="row.id"
                                                :class="{
                                                    'oficio-subtotal-row': row.id.startsWith('subtotal-'),
                                                    'oficio-general-total-row': row.id === 'general-total',
                                                }"
                                            >
                                                <template
                                                    v-for="(column, columnIndex) in element.columns"
                                                    :key="`${row.id}-${column.id}`"
                                                >
                                                    <td
                                                        v-if="!isTotalRow(row) || columnIndex === 0 || columnIndex >= Math.max(1, element.columns.length - 2)"
                                                        :colspan="isTotalRow(row) && columnIndex === 0 && element.columns.length > 3 ? element.columns.length - 2 : undefined"
                                                        class="border px-1 py-0.5 align-top"
                                                        :style="{ borderColor: element.style.border_color, borderWidth: `${element.style.border_width_pt * zoom}pt` }"
                                                    >
                                                        <span
                                                            v-text-content="row.cells[columnIndex] ?? ''"
                                                            class="oficio-table-editable"
                                                            contenteditable="plaintext-only"
                                                            role="textbox"
                                                            :aria-label="`Celda ${rowIndex + 1}, ${column.label}`"
                                                            spellcheck="false"
                                                            @focus="beginTextSession($event, element.id)"
                                                            @blur="finishTextSession"
                                                            @input="updateTableCell($event, element.id, rowIndex, columnIndex)"
                                                        ></span>
                                                    </td>
                                                </template>
                                            </tr>
                                        </tbody>
                                    </table>
                                    <button
                                        v-if="selectedElementId === element.id"
                                        type="button"
                                        class="oficio-drag-handle"
                                        aria-label="Mover tabla"
                                        title="Arrastrar para mover"
                                        @pointerdown.stop="startMoveHandle($event, element)"
                                    >⠿</button>
                                    <span v-if="isOverflowing(element)" class="oficio-overflow-tag">Fuera de página</span>
                                    <button
                                        v-for="handle in selectedElementId === element.id ? resizeHandles : []"
                                        :key="handle"
                                        type="button"
                                        class="oficio-resize-handle"
                                        :class="`handle-${handle}`"
                                        :aria-label="`Cambiar tamaño ${handle}`"
                                        @pointerdown.stop="startResize($event, element, handle)"
                                    ></button>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </main>

            <aside class="oficio-properties border-t border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900 lg:border-l lg:border-t-0" aria-label="Propiedades">
                <div class="mb-4 flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Propiedades</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ selectedElement ? `Elemento ${selectedElement.type}` : 'Página del documento' }}</p>
                    </div>
                    <span v-if="selectedElement && isOverflowing(selectedElement)" class="rounded-full bg-amber-100 px-2 py-1 text-[10px] font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">Desbordado</span>
                </div>

                <template v-if="selectedElement">
                    <div class="grid grid-cols-2 gap-3">
                        <label class="oficio-field col-span-2">Página
                            <select :value="selectedElement.page" @change="setElementPage($event, selectedElement.id)">
                                <option value="1">Página 1</option>
                                <option value="2">Página 2</option>
                            </select>
                        </label>
                        <label class="oficio-field">X (mm)<input type="number" step="0.1" :value="selectedElement.x" @change="setElementNumber($event, selectedElement.id, 'x')"></label>
                        <label class="oficio-field">Y (mm)<input type="number" step="0.1" :value="selectedElement.y" @change="setElementNumber($event, selectedElement.id, 'y')"></label>
                        <label class="oficio-field">Ancho (mm)<input type="number" min="1" step="0.1" :value="selectedElement.width" @change="setElementNumber($event, selectedElement.id, 'width')"></label>
                        <label class="oficio-field">Alto (mm)<input type="number" min="1" step="0.1" :value="selectedElement.height" @change="setElementNumber($event, selectedElement.id, 'height')"></label>
                    </div>

                    <template v-if="selectedElement.type === 'text'">
                        <hr class="my-4 border-slate-200 dark:border-slate-700">
                        <h3 class="mb-3 text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">Texto</h3>
                        <div class="grid gap-3">
                            <label class="oficio-field">Tipografía
                                <select :value="selectedElement.style.font_family" @change="setTextStyle($event, 'font_family')">
                                    <option v-for="font in fontFamilies" :key="font" :value="font">{{ font }}</option>
                                </select>
                            </label>
                            <div class="grid grid-cols-2 gap-3">
                                <label class="oficio-field">Tamaño (pt)<input type="number" min="4" max="144" step="0.5" :value="selectedElement.style.font_size_pt" @change="setTextStyle($event, 'font_size_pt')"></label>
                                <label class="oficio-field">Color<input type="color" :value="selectedElement.style.color" @change="setTextStyle($event, 'color')"></label>
                            </div>
                            <div class="grid grid-cols-3 gap-2">
                                <label class="oficio-check"><input type="checkbox" :checked="selectedElement.style.bold" @change="setTextStyle($event, 'bold')"><span>Negrita</span></label>
                                <label class="oficio-check"><input type="checkbox" :checked="selectedElement.style.italic" @change="setTextStyle($event, 'italic')"><span>Cursiva</span></label>
                                <label class="oficio-check"><input type="checkbox" :checked="selectedElement.style.underline" @change="setTextStyle($event, 'underline')"><span>Subrayado</span></label>
                            </div>
                            <label class="oficio-field">Alineación
                                <select :value="selectedElement.style.align" @change="setTextStyle($event, 'align')">
                                    <option value="left">Izquierda</option><option value="center">Centrada</option><option value="right">Derecha</option><option value="justify">Justificada</option>
                                </select>
                            </label>
                            <div class="grid grid-cols-2 gap-3">
                                <label class="oficio-field">Interlineado<input type="number" min="0.75" max="3" step="0.05" :value="selectedElement.style.line_height" @change="setTextStyle($event, 'line_height')"></label>
                                <label class="oficio-field">Espaciado (pt)<input type="number" min="-5" max="20" step="0.1" :value="selectedElement.style.letter_spacing_pt" @change="setTextStyle($event, 'letter_spacing_pt')"></label>
                            </div>
                        </div>
                    </template>

                    <template v-else-if="selectedElement.type === 'image'">
                        <hr class="my-4 border-slate-200 dark:border-slate-700">
                        <label class="oficio-field">Recurso
                            <select :value="selectedElement.asset" @change="(event) => {
                                const value = inputString(event);
                                if (value && ASSETS.includes(value as (typeof ASSETS)[number])) {
                                    editElement(selectedElement.id, (element) => {
                                        if (element.type === 'image') {
                                            element.asset = value as ImageElement['asset'];
                                        }
                                    });
                                }
                            }">
                                <option v-for="asset in ASSETS" :key="asset" :value="asset">{{ asset }}</option>
                            </select>
                        </label>
                    </template>

                    <template v-else>
                        <hr class="my-4 border-slate-200 dark:border-slate-700">
                        <h3 class="mb-3 text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">Tabla</h3>
                        <div class="grid gap-3">
                            <label class="oficio-field">Tipografía
                                <select :value="selectedElement.style.font_family" @change="setTableStyle($event, 'font_family')">
                                    <option v-for="font in fontFamilies" :key="font" :value="font">{{ font }}</option>
                                </select>
                            </label>
                            <div class="grid grid-cols-2 gap-3">
                                <label class="oficio-field">Tamaño (pt)<input type="number" min="4" max="144" step="0.5" :value="selectedElement.style.font_size_pt" @change="setTableStyle($event, 'font_size_pt')"></label>
                                <label class="oficio-field">Color<input type="color" :value="selectedElement.style.color" @change="setTableStyle($event, 'color')"></label>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <label class="oficio-field">Borde<input type="color" :value="selectedElement.style.border_color" @change="setTableStyle($event, 'border_color')"></label>
                                <label class="oficio-field">Grosor (pt)<input type="number" min="0" max="8" step="0.1" :value="selectedElement.style.border_width_pt" @change="setTableStyle($event, 'border_width_pt')"></label>
                            </div>
                            <label class="oficio-field">Fondo de encabezado<input type="color" :value="selectedElement.style.header_background" @change="setTableStyle($event, 'header_background')"></label>
                        </div>
                        <div class="mt-4 grid grid-cols-2 gap-2">
                            <button type="button" class="oficio-small-button" :disabled="selectedElement.columns.length >= MAX_TABLE_COLUMNS" @click="addTableColumn">＋ Columna</button>
                            <button type="button" class="oficio-small-button" :disabled="selectedElement.columns.length <= 1" @click="removeTableColumn">− Columna</button>
                            <button type="button" class="oficio-small-button" :disabled="selectedElement.rows.length >= MAX_TABLE_ROWS" @click="addTableRow">＋ Fila</button>
                            <button type="button" class="oficio-small-button" :disabled="selectedElement.rows.length <= 1" @click="removeTableRow">− Fila</button>
                        </div>
                        <p class="mt-3 text-xs leading-5 text-slate-500 dark:text-slate-400">Edita las celdas directamente en la página.</p>
                    </template>

                    <button type="button" class="mt-5 w-full rounded-lg border border-red-200 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50 dark:border-red-900 dark:text-red-300 dark:hover:bg-red-950/40" @click="removeSelected">Eliminar elemento</button>
                </template>

                <template v-else>
                    <label class="oficio-field">Orientación
                        <select :value="documentModel.page.orientation" @change="changeOrientation">
                            <option value="portrait">Vertical — Carta</option>
                            <option value="landscape">Horizontal — Carta</option>
                        </select>
                    </label>
                    <hr class="my-4 border-slate-200 dark:border-slate-700">
                    <h3 class="mb-3 text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">Márgenes (mm)</h3>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="oficio-field">Superior<input type="number" min="0" max="100" step="0.5" :value="documentModel.page.margins.top" @change="updateMargin($event, 'top')"></label>
                        <label class="oficio-field">Inferior<input type="number" min="0" max="100" step="0.5" :value="documentModel.page.margins.bottom" @change="updateMargin($event, 'bottom')"></label>
                        <label class="oficio-field">Izquierdo<input type="number" min="0" max="100" step="0.5" :value="documentModel.page.margins.left" @change="updateMargin($event, 'left')"></label>
                        <label class="oficio-field">Derecho<input type="number" min="0" max="100" step="0.5" :value="documentModel.page.margins.right" @change="updateMargin($event, 'right')"></label>
                    </div>
                    <p class="mt-4 text-xs leading-5 text-slate-500 dark:text-slate-400">Selecciona un elemento de la hoja para editar su posición, tamaño y formato.</p>
                </template>
            </aside>
        </div>
    </section>
</template>


