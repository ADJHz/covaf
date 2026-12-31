<script setup>
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, reactive, ref, watch } from "vue";
import BillingPagination from "../components/BillingPagination.vue";
import BillingSpinner from "../components/BillingSpinner.vue";
import { cachedGet, invalidateGetCache } from "../api";

const DOCUMENTS_PER_PAGE = 20;
const AVAILABLE_RECORDS_PER_PAGE = 25;
const loadOfficeVisualEditor = () => import("../components/OficioVisualEditor.vue");
const OficioVisualEditor = defineAsyncComponent(loadOfficeVisualEditor);

const props = defineProps({
  page: { type: String, required: true },
  canViewBilling: { type: String, default: "false" },
  canImport: { type: String, default: "false" },
  canManageCatalogs: { type: String, default: "false" },
  canManageRecords: { type: String, default: "false" },
  canGenerateDocuments: { type: String, default: "false" },
});
const page = props.page;

const catalogNames = {
  CC: "Centros de costos",
  T: "Talleres",
  REVISORES: "Revisores",
  AFECTA: "Afectación presupuestal",
  BZ: "Catálogo BZ",
  P: "Padron Vehicular",
};
const canViewBilling = computed(() => props.canViewBilling === "true");
const canImport = computed(() => props.canImport === "true");
const canManageCatalogs = computed(() => props.canManageCatalogs === "true");
const canManageRecords = computed(() => props.canManageRecords === "true");
const canGenerateDocuments = computed(() => props.canGenerateDocuments === "true");

const loading = ref(true);
const saving = ref(false);
const error = ref("");
const success = ref("");
const search = ref("");
const documentSearch = ref("");
const pageNumber = ref(1);
const recordPageNumber = ref(1);
const pageData = ref(null);
const dashboard = ref(null);
const selectedCatalog = ref("CC");
const preview = ref(null);
const activeImport = ref(null);
const importDetailsLoading = ref(false);
const importFile = ref(null);
const selectedRecords = ref([]);
const documentType = ref("oficio");
const previewDocument = ref(null);
const officeDraft = ref(null);
const officeDraftPage = ref(null);
const officeDraftContent = ref(null);
const officeEditorOpen = ref(false);
const officeEditorSaving = ref(false);
const officeEditorSaveStatus = ref("saved");
const officeEditorSavedSnapshot = ref("");
const editCatalogEntry = ref(null);
const catalogDialogOpen = ref(false);
const editWorkOrder = ref(null);
const pendingNavigationLoading = ref(false);
const attributeRows = ref([]);
const catalogDialogError = ref("");
const documentPreviewLoading = ref(false);
const recordForm = reactive({});
const requestForm = reactive({
  elaboration_date: "",
  invoice_number: "",
  invoice_date: "",
  applicant: "",
  manual_odometer: "",
});
const entryForm = reactive({ catalog_key: "CC", code: "", label: "" });
let importPollTimer = null;
let loadController = null;
let loadRequestId = 0;
let importDetailsController = null;
let importDetailsRequestId = 0;
let nextAttributeRowId = 0;
let officeEditorSaveTimer = null;

const rows = computed(() => pageData.value?.data?.data ?? []);
const officeDrafts = computed(() => officeDraftPage.value?.data ?? []);
const availableRecordPage = ref(null);
const availableRecords = computed(() => availableRecordPage.value?.data ?? []);
const catalogAttributes = computed(() => {
  const firstItem = rows.value[0]?.attributes;
  return firstItem && typeof firstItem === "object" ? Object.keys(firstItem) : [];
});
const pageCount = computed(() => pageData.value?.data?.last_page ?? 1);
const currentPage = computed(() => pageData.value?.data?.current_page ?? 1);
const totalRows = computed(() => pageData.value?.data?.total ?? 0);
const recordPageCount = computed(() => availableRecordPage.value?.last_page ?? 1);
const currentRecordPage = computed(() => availableRecordPage.value?.current_page ?? 1);
const totalAvailableRecords = computed(() => availableRecordPage.value?.total ?? 0);
const requestDetailsComplete = computed(() =>
  Object.values(requestForm).every((value) => value.trim() !== "")
);
const officeEditorDirty = computed(() =>
  JSON.stringify(officeDraftContent.value) !== officeEditorSavedSnapshot.value
);
const recordColumns = [
  { label: "FOLIO", value: (item) => item.folio || "—" },
  {
    label: "FECHA DE ELABORACIÓN",
    value: (item) =>
      formatDate(
        item.billing_record?.elaboration_date ||
          item.billing_record?.documents?.[0]?.created_at
      ),
  },
  {
    label: "TIPO DE REPARACIÓN",
    value: (item) => item.repair_type || "—",
  },
  { label: "FECHA DE OT", value: (item) => formatDate(item.ot_date) },
  { label: "OT", value: (item) => item.work_order_number || "—" },
  { label: "SOLICITUD", value: (item) => item.request_number || "—" },
  { label: "RDC", value: (item) => item.rdc_number || "—" },
  {
    label: "OFICIO",
    value: (item) =>
      item.billing_record?.office_sequence ||
      item.billing_record?.documents?.[0]?.settings?.office_number ||
      "—",
  },
  { label: "FACTURA", value: (item) => item.billing_record?.invoice_number || "—" },
  {
    label: "FECHA FACTURA",
    value: (item) => formatDate(item.billing_record?.invoice_date),
  },
  {
    label: "TALLER",
    value: (item) => item.workshop_name || item.vendor_name || "—",
  },
  { label: "CENTRO DE COSTOS", value: (item) => item.cost_center || "—" },
  {
    label: "CLAVE PRESUPUESTAL REPARACIONES",
    value: (item) => item.repair_budget || "—",
  },
  {
    label: "CLAVE PRESUPUESTAL VERIFICACIONES",
    value: (item) => item.verification_budget || "—",
  },
  {
    label: "IMPORTE DE REPARACIONES",
    value: (item) => formatOptionalMoney(item.repair_amount),
  },
  {
    label: "IMPORTE DE VERIFICACIONES",
    value: (item) => formatOptionalMoney(item.verification_amount),
  },
  { label: "IMPORTE", value: (item) => formatOptionalMoney(item.total_amount) },
  { label: "SOLICITANTE:", value: (item) => item.billing_record?.applicant || "—" },
  {
    label: "KILOMETRAJE",
    value: (item) => item.billing_record?.manual_odometer || item.odometer || "—",
  },
  { label: "PLACA", value: (item) => item.license_plate || "—" },
  { label: "MARCA", value: (item) => item.make || "—" },
  { label: "LINEA", value: (item) => item.line || "—" },
  { label: "RESGUARDO", value: (item) => item.inventory_number || "—" },
  { label: "SERIE", value: (item) => item.serial_number || "—" },
  { label: "MODELO", value: (item) => item.model || "—" },
  { label: "CL", value: (item) => item.cylinders || "—" },
  { label: "NOMBRE COMERCIAL", value: (item) => item.vendor_name || "—" },
  { label: "HOLDING", value: (item) => item.holding || "—" },
  { label: "ESPECÍFICO DE REPARACIÓN", value: (item) => item.repair_detail || "—" },
  { label: "TIPO CC", value: (item) => item.cost_center_type || "—" },
  { label: "PROYECTO", value: (item) => item.project || "—" },
  {
    label: "REVISO",
    value: (item) => item.billing_record?.reviewer_abbreviation || "—",
  },
  { label: "VALIDA", value: (item) => item.billing_record?.validated_by || "—" },
];
const workOrderColumnCount = computed(() =>
  page === "records" ? recordColumns.length + 1 : 5
);

function csrfToken() {
  return document.querySelector('meta[name="csrf-token"]')?.content ?? "";
}

async function request(path, method = "GET", body = null, { signal } = {}) {
  const headers = {
    Accept: "application/json",
    "X-Requested-With": "XMLHttpRequest",
    "X-CSRF-TOKEN": csrfToken(),
  };
  const options = { method, credentials: "same-origin", headers };

  if (body instanceof FormData) {
    options.body = body;
  } else if (body !== null) {
    headers["Content-Type"] = "application/json";
    options.body = JSON.stringify(body);
  }

  if (method === "GET" && signal) {
    options.signal = signal;
  }

  const loadPayload = async () => {
    const response = await fetch(path, options);
    if (response.ok && method !== "GET") {
      invalidateGetCache();
    }
    const contentType = response.headers.get("content-type") ?? "";
    const payload = contentType.includes("application/json") ? await response.json() : null;

    if (!response.ok) {
      const validationMessage = payload?.errors
        ? Object.values(payload.errors).flat()[0]
        : null;
      throw new Error(
        validationMessage || payload?.message || `La solicitud falló (${response.status}).`
      );
    }

    return payload;
  };

  if (method === "GET" && path.startsWith("/api/billing/catalogs?")) {
    return cachedGet(path, 10_000, loadPayload, { signal });
  }

  return loadPayload();
}

function setMessage(message, type = "error") {
  error.value = type === "error" ? message : "";
  success.value = type === "success" ? message : "";
}

function queryString(perPage = 25, page = pageNumber.value, searchTerm = search.value) {
  const params = new URLSearchParams();
  if (searchTerm.trim()) params.set("search", searchTerm.trim());
  params.set("per_page", String(perPage));
  params.set("page", String(page));
  return params.toString();
}

async function load() {
  loadController?.abort();
  importDetailsController?.abort();
  importDetailsRequestId += 1;
  const controller = new AbortController();
  loadController = controller;
  const { signal } = controller;
  const requestId = ++loadRequestId;
  loading.value = true;
  error.value = "";
  try {
    if (props.page === "dashboard") {
      const response = await request("/api/billing/dashboard", "GET", null, { signal });
      if (requestId !== loadRequestId) return;
      dashboard.value = response.data;
    } else if (props.page === "imports") {
      const response = await request(`/api/billing/imports?page=${pageNumber.value}`, "GET", null, { signal });
      if (requestId !== loadRequestId) return;
      pageData.value = response;
      if (activeImport.value?.id) {
        await loadImport(activeImport.value.id, { signal, loadRequestId: requestId });
      }
    } else if (props.page === "work-orders" || props.page === "records") {
      const response = await request(`/api/billing/work-orders?${queryString()}`, "GET", null, { signal });
      if (requestId !== loadRequestId) return;
      pageData.value = response;
    } else if (props.page === "catalogs") {
      const response = await request(
        `/api/billing/catalogs?catalog=${encodeURIComponent(
          selectedCatalog.value
        )}&${queryString()}`,
        "GET",
        null,
        { signal }
      );
      if (requestId !== loadRequestId) return;
      pageData.value = response;
    } else if (props.page === "documents") {
      const requests = [
        request(
          `/api/billing/documents?page=${pageNumber.value}&per_page=${DOCUMENTS_PER_PAGE}`,
          "GET",
          null,
          { signal }
        ),
        request(
          `/api/billing/documents/drafts?per_page=${DOCUMENTS_PER_PAGE}`,
          "GET",
          null,
          { signal }
        ),
        canViewBilling.value
          ? request(
              `/api/billing/records?${queryString(
                AVAILABLE_RECORDS_PER_PAGE,
                recordPageNumber.value,
                documentSearch.value
              )}`,
              "GET",
              null,
              { signal }
            )
          : Promise.resolve(null),
      ];
      const [documentResponse, draftResponse, recordResponse] = await Promise.all(requests);
      if (requestId !== loadRequestId) return;
      pageData.value = documentResponse;
      officeDraftPage.value = draftResponse.data;
      availableRecordPage.value = recordResponse?.data ?? null;
    }
  } catch (exception) {
    if (requestId === loadRequestId && !signal.aborted) {
      error.value = exception.message || "No se pudo cargar la información de facturación.";
    }
  } finally {
    if (requestId === loadRequestId) {
      loading.value = false;
    }
  }
}

async function searchRecords() {
  pageNumber.value = 1;
  await load();
}

async function searchAvailableRecords() {
  recordPageNumber.value = 1;
  await load();
}

async function goToPage(nextPage) {
  pageNumber.value = nextPage;
  await load();
}

async function goToRecordPage(nextPage) {
  recordPageNumber.value = nextPage;
  await load();
}

function formatDate(value) {
  if (!value) return "—";
  const date = /^\d{4}-\d{2}-\d{2}$/.test(value)
    ? new Date(`${value}T12:00:00`)
    : new Date(value);
  return Number.isNaN(date.getTime()) ? value : date.toLocaleDateString("es-MX");
}

function formatOptionalMoney(value) {
  return value === null || value === undefined || value === "" ? "—" : formatMoney(value);
}

function formatMoney(value) {
  const amount = Number(value);
  return Number.isFinite(amount)
    ? new Intl.NumberFormat("es-MX", { style: "currency", currency: "MXN" }).format(
        amount
      )
    : value || "—";
}

function recordLabel(record) {
  const order = record.work_order ?? {};
  return `${order.work_order_number || "OT sin número"} · ${
    order.license_plate || "Sin placa"
  } · OFICIO: ${record.office_sequence || "Sin capturar"}`;
}

function hasOfficeSequence(item) {
  return String(item.billing_record?.office_sequence ?? "").trim() !== "";
}

function padronStatusMessage(status) {
  return (
    {
      matched:
        "Los datos vehiculares disponibles se completaron desde el Padrón Vehicular.",
      matched_zero_prefix:
        "Los datos se encontraron en el Padrón al agregar el 0 inicial de esta placa numérica.",
      ambiguous:
        "Hay datos distintos para esta placa en el Padrón. Los campos contradictorios se dejaron vacíos para evitar errores.",
      not_found:
        "No se encontró esta placa en el Padrón Vehicular; sus datos vehiculares seguirán vacíos.",
      missing_plate: "Esta orden no tiene una placa para consultar el Padrón Vehicular.",
    }[status] ??
    "Se consultará el Padrón Vehicular por placa cuando exista una coincidencia."
  );
}

function statusLabel(status) {
  return (
    {
      preview: "Pendiente de confirmar",
      queued: "En cola",
      processing: "Procesando",
      completed: "Completada",
      failed: "Fallida",
    }[status] ?? status
  );
}

async function previewWorkbook() {
  if (!canImport.value || !importFile.value) {
    setMessage("Selecciona un archivo Excel válido antes de continuar.");
    return;
  }

  saving.value = true;
  setMessage("");
  try {
    const formData = new FormData();
    formData.append("file", importFile.value);
    const response = await request("/api/billing/imports/preview", "POST", formData);
    preview.value = response.data;
    importFile.value = null;
    setMessage(
      "El libro pasó la validación. Revisa el resumen antes de confirmar.",
      "success"
    );
    await load();
  } catch (exception) {
    setMessage(exception.message || "No se pudo validar el libro Excel.");
  } finally {
    saving.value = false;
  }
}

async function confirmImport() {
  if (!preview.value?.import_id || !canImport.value) return;

  saving.value = true;
  setMessage("");
  try {
    const response = await request(
      `/api/billing/imports/${preview.value.import_id}/confirm`,
      "POST",
      {}
    );
    activeImport.value = response.data;
    preview.value = null;
    setMessage(
      "Importación confirmada. El avance se actualizará mientras el proceso esté activo.",
      "success"
    );
    await load();
    startImportPolling();
  } catch (exception) {
    setMessage(exception.message || "No se pudo confirmar la importación.");
  } finally {
    saving.value = false;
  }
}

async function loadImport(importId, { signal, loadRequestId: expectedLoadRequestId } = {}) {
  importDetailsController?.abort();
  importDetailsController = null;
  if (!signal) {
    importDetailsController = new AbortController();
    signal = importDetailsController.signal;
  }
  const requestId = ++importDetailsRequestId;
  importDetailsLoading.value = true;
  try {
    const response = await request(`/api/billing/imports/${importId}`, "GET", null, { signal });
    if (
      requestId !== importDetailsRequestId ||
      signal.aborted ||
      (expectedLoadRequestId !== undefined && expectedLoadRequestId !== loadRequestId)
    ) {
      return;
    }

    activeImport.value = response.data;
    if (!["queued", "processing"].includes(response.data.status)) {
      window.clearInterval(importPollTimer);
      importPollTimer = null;
    } else if (importPollTimer === null) {
      startImportPolling();
    }
  } catch (exception) {
    if (
      requestId === importDetailsRequestId &&
      !signal.aborted &&
      (expectedLoadRequestId === undefined || expectedLoadRequestId === loadRequestId)
    ) {
      error.value =
        exception.message || "No se pudo consultar el avance de la importación.";
    }
  } finally {
    if (requestId === importDetailsRequestId) {
      importDetailsLoading.value = false;
    }
  }
}

function startImportPolling() {
  window.clearInterval(importPollTimer);
  importPollTimer = window.setInterval(() => {
    if (activeImport.value?.id) loadImport(activeImport.value.id);
  }, 2500);
}

function openCatalogEntry(entry = null) {
  editCatalogEntry.value = entry;
  catalogDialogOpen.value = true;
  catalogDialogError.value = "";
  entryForm.catalog_key = selectedCatalog.value;
  entryForm.code = entry?.code ?? "";
  entryForm.label = entry?.label ?? "";
  attributeRows.value = Object.entries(entry?.attributes ?? {}).map(([key, value]) => ({
    id: ++nextAttributeRowId,
    key,
    value: value === null ? "" : String(value),
  }));
}

function addCatalogAttribute() {
  if (attributeRows.value.length >= 30) return;

  attributeRows.value.push({
    id: ++nextAttributeRowId,
    key: "",
    value: "",
  });
}

function removeCatalogAttribute(id) {
  attributeRows.value = attributeRows.value.filter((attribute) => attribute.id !== id);
}

function catalogAttributesPayload() {
  const attributes = {};
  for (const attribute of attributeRows.value) {
    const key = attribute.key.trim();
    const value = attribute.value;

    if (!key) {
      if (value.trim()) {
        throw new Error("Escribe el nombre del campo antes de guardar su valor.");
      }
      continue;
    }
    if (Object.prototype.hasOwnProperty.call(attributes, key)) {
      throw new Error(`El campo "${key}" está repetido. Cambia uno de los nombres.`);
    }

    attributes[key] = value.trim() === "" ? null : value;
  }

  if (Object.keys(attributes).length > 30) {
    throw new Error("Un registro puede tener como máximo 30 campos.");
  }

  return Object.keys(attributes).length
    ? attributes
    : { Nombre: entryForm.label.trim() || entryForm.code.trim() };
}

async function saveCatalogEntry() {
  saving.value = true;
  catalogDialogError.value = "";
  setMessage("");
  try {
    if (!entryForm.code.trim() && !entryForm.label.trim()) {
      throw new Error("Captura un código o un nombre para el registro.");
    }
    if (entryForm.catalog_key === "REVISORES" && !entryForm.code.trim()) {
      throw new Error("Captura la abreviación de la persona que revisa.");
    }

    const attributes = catalogAttributesPayload();
    const payload = {
      catalog_key: entryForm.catalog_key,
      code: entryForm.code.trim() || null,
      label: entryForm.label.trim() || null,
      attributes,
    };
    await request(
      editCatalogEntry.value
        ? `/api/billing/catalogs/${editCatalogEntry.value.id}`
        : "/api/billing/catalogs",
      editCatalogEntry.value ? "PUT" : "POST",
      payload
    );
    editCatalogEntry.value = null;
    catalogDialogOpen.value = false;
    await load();
    setMessage("El registro del catálogo se guardó correctamente.", "success");
  } catch (exception) {
    catalogDialogError.value =
      exception.message || "No se pudo guardar el registro del catálogo.";
  } finally {
    saving.value = false;
  }
}

async function archiveCatalogEntry(entry) {
  if (
    !window.confirm(
      `¿Deseas desactivar el registro "${entry.label || entry.code || entry.id}"?`
    )
  )
    return;

  saving.value = true;
  setMessage("");
  try {
    await request(`/api/billing/catalogs/${entry.id}`, "DELETE");
    await load();
    setMessage("El registro se desactivó.", "success");
  } catch (exception) {
    setMessage(exception.message || "No se pudo desactivar el registro.");
  } finally {
    saving.value = false;
  }
}

function openWorkOrder(item) {
  if (hasOfficeSequence(item)) return;

  editWorkOrder.value = item;
  recordForm.office_sequence = "";
}

function closeWorkOrder() {
  if (recordForm.office_sequence.trim() !== "") {
    const confirmed = window.confirm(
      "El número de OFICIO que escribiste no se ha guardado. ¿Quieres descartarlo?"
    );
    if (!confirmed) return;
  }

  editWorkOrder.value = null;
  recordForm.office_sequence = "";
}

async function getPendingWorkOrder(direction, afterId = null) {
  const params = new URLSearchParams({
    pending_only: "1",
    per_page: "1",
    direction,
  });
  if (afterId) params.set("after_id", String(afterId));

  const response = await request(`/api/billing/work-orders?${params}`);
  return response.data?.data?.[0] ?? null;
}

async function navigatePending(direction, afterId = editWorkOrder.value?.id) {
  if (pendingNavigationLoading.value) return;

  const currentId = afterId ?? null;
  if (currentId && recordForm.office_sequence.trim() !== "") {
    const confirmed = window.confirm(
      "El número de OFICIO que escribiste no se ha guardado. ¿Quieres descartarlo y continuar?"
    );
    if (!confirmed) return;
  }

  pendingNavigationLoading.value = true;
  setMessage("");
  try {
    let nextWorkOrder = await getPendingWorkOrder(direction, currentId);
    if (!nextWorkOrder) {
      nextWorkOrder = await getPendingWorkOrder(direction);
    }

    if (!nextWorkOrder) {
      editWorkOrder.value = null;
      setMessage("No quedan órdenes pendientes de capturar OFICIO.", "success");
      return;
    }

    if (currentId && nextWorkOrder.id === currentId) {
      setMessage(
        "No hay otra orden pendiente. Captura el OFICIO para continuar.",
        "success"
      );
      return;
    }

    editWorkOrder.value = nextWorkOrder;
    recordForm.office_sequence = "";
  } catch (exception) {
    setMessage(exception.message || "No se pudo cargar la siguiente orden pendiente.");
  } finally {
    pendingNavigationLoading.value = false;
  }
}

async function saveRecord() {
  if (!editWorkOrder.value || hasOfficeSequence(editWorkOrder.value)) return;

  saving.value = true;
  setMessage("");
  try {
    const completedWorkOrder = editWorkOrder.value;
    const response = await request(
      `/api/billing/work-orders/${completedWorkOrder.id}/record`,
      "PUT",
      {
        office_sequence: recordForm.office_sequence.trim(),
      }
    );
    completedWorkOrder.billing_record = response.data;
    editWorkOrder.value = null;
    recordForm.office_sequence = "";
    await navigatePending("next", completedWorkOrder.id);

    if (editWorkOrder.value && !error.value) {
      setMessage(
        "El OFICIO se guardó. Se abrió la siguiente orden pendiente.",
        "success"
      );
    }
  } catch (exception) {
    setMessage(exception.message || "No se pudo guardar el OFICIO.");
  } finally {
    saving.value = false;
  }
}

function dateInputValue(value) {
  if (typeof value !== "string") return "";
  const date = value.slice(0, 10);
  return /^\d{4}-\d{2}-\d{2}$/.test(date) ? date : "";
}

function resetRequestForm(record = null) {
  requestForm.elaboration_date = dateInputValue(record?.elaboration_date);
  requestForm.invoice_number = record?.invoice_number || "";
  requestForm.invoice_date = dateInputValue(record?.invoice_date);
  requestForm.applicant = record?.applicant || "";
  requestForm.manual_odometer = record?.manual_odometer || "";
}

function changeDocumentType() {
  selectedRecords.value = [];
  resetRequestForm();
}

function toggleRecord(id, record) {
  if (selectedRecords.value.includes(id)) {
    selectedRecords.value = selectedRecords.value.filter(
      (selectedId) => selectedId !== id
    );
    if (documentType.value === "solicitud") resetRequestForm();
    return;
  }

  selectedRecords.value =
    documentType.value === "solicitud"
      ? [id]
      : [...selectedRecords.value, id];
  if (documentType.value === "solicitud") resetRequestForm(record);
}

async function generateDocument() {
  if (!canGenerateDocuments.value || selectedRecords.value.length === 0) return;
  if (documentType.value === "solicitud" && !requestDetailsComplete.value) return;
  saving.value = true;
  setMessage("");
  try {
    const payload = {
      document_type: documentType.value,
      billing_record_ids: selectedRecords.value,
    };
    if (documentType.value === "solicitud") {
      Object.assign(payload, requestForm);
    }
    const response = await request("/api/billing/documents", "POST", payload);
    previewDocument.value = response.data;
    selectedRecords.value = [];
    resetRequestForm();
    await load();
    setMessage("El PDF quedó guardado en el historial protegido.", "success");
  } catch (exception) {
    setMessage(exception.message || "No se pudo generar el documento.");
  } finally {
    saving.value = false;
  }
}

function openOfficeDraft(draft) {
  officeDraft.value = draft;
  officeDraftContent.value = draft.content;
  officeEditorSavedSnapshot.value = JSON.stringify(draft.content);
  officeEditorSaveStatus.value = "saved";
  officeEditorOpen.value = true;
  selectedRecords.value = [];
}

async function createOfficeDraft() {
  if (!canGenerateDocuments.value || selectedRecords.value.length === 0 || officeEditorSaving.value) {
    return;
  }

  officeEditorSaving.value = true;
  setMessage("");
  try {
    const [response] = await Promise.all([
      request("/api/billing/documents/drafts", "POST", {
        billing_record_ids: selectedRecords.value,
      }),
      loadOfficeVisualEditor(),
    ]);
    openOfficeDraft(response.data);
  } catch (exception) {
    setMessage(exception.message || "No se pudo abrir el editor del oficio.");
  } finally {
    officeEditorSaving.value = false;
  }
}

async function editOfficeDocument(documentId) {
  if (!canGenerateDocuments.value || officeEditorSaving.value) return;

  officeEditorSaving.value = true;
  setMessage("");
  try {
    const [response] = await Promise.all([
      request(`/api/billing/documents/${documentId}/draft`, "POST"),
      loadOfficeVisualEditor(),
    ]);
    openOfficeDraft(response.data);
  } catch (exception) {
    setMessage(exception.message || "No se pudo abrir la versión para edición.");
  } finally {
    officeEditorSaving.value = false;
  }
}

async function resumeOfficeDraft(draftId) {
  if (!canGenerateDocuments.value || officeEditorSaving.value) return;

  officeEditorSaving.value = true;
  setMessage("");
  try {
    const [response] = await Promise.all([
      request(`/api/billing/documents/drafts/${draftId}`),
      loadOfficeVisualEditor(),
    ]);
    openOfficeDraft(response.data);
  } catch (exception) {
    setMessage(exception.message || "No se pudo reabrir el borrador del oficio.");
  } finally {
    officeEditorSaving.value = false;
  }
}

async function saveOfficeDraft(content = officeDraftContent.value) {
  if (!officeDraft.value || !content || officeEditorSaving.value) return false;

  const submittedContent = JSON.parse(JSON.stringify(content));
  const submittedSnapshot = JSON.stringify(submittedContent);
  let documentChangedDuringSave = false;
  officeEditorSaving.value = true;
  officeEditorSaveStatus.value = "saving";
  setMessage("");
  try {
    const response = await request(
      `/api/billing/documents/drafts/${officeDraft.value.id}`,
      "PUT",
      { content: submittedContent }
    );
    officeDraft.value = response.data;
    const savedContent = response.data.content ?? submittedContent;
    officeEditorSavedSnapshot.value = JSON.stringify(savedContent);
    if (JSON.stringify(officeDraftContent.value) === submittedSnapshot) {
      officeDraftContent.value = savedContent;
      officeEditorSaveStatus.value = "saved";
    } else {
      officeEditorSaveStatus.value = "unsaved";
      documentChangedDuringSave = true;
    }
    return true;
  } catch (exception) {
    officeEditorSaveStatus.value = "unsaved";
    setMessage(exception.message || "No se pudo guardar el borrador del oficio.");
    return false;
  } finally {
    officeEditorSaving.value = false;
    if (documentChangedDuringSave && officeEditorOpen.value) {
      window.clearTimeout(officeEditorSaveTimer);
      officeEditorSaveTimer = window.setTimeout(() => {
        void saveOfficeDraft();
      }, 900);
    }
  }
}

async function publishOfficeDraft(content) {
  if (!officeDraft.value || officeEditorSaving.value) return;

  setMessage("");
  window.clearTimeout(officeEditorSaveTimer);
  if (JSON.stringify(content) !== officeEditorSavedSnapshot.value) {
    officeDraftContent.value = content;
    if (!(await saveOfficeDraft(content))) return;
  }

  officeEditorSaving.value = true;
  officeEditorSaveStatus.value = "saving";
  try {
    const response = await request(
      `/api/billing/documents/drafts/${officeDraft.value.id}/publish`,
      "POST"
    );
    previewDocument.value = response.data;
    officeEditorOpen.value = false;
    officeDraft.value = null;
    officeDraftContent.value = null;
    officeEditorSavedSnapshot.value = "";
    await load();
    setMessage("El oficio se publicó y quedó guardado como una nueva versión.", "success");
  } catch (exception) {
    officeEditorSaveStatus.value = "unsaved";
    setMessage(exception.message || "No se pudo publicar el oficio.");
  } finally {
    officeEditorSaving.value = false;
  }
}

async function closeOfficeEditor() {
  window.clearTimeout(officeEditorSaveTimer);
  if (officeEditorDirty.value && !(await saveOfficeDraft())) return;
  officeEditorOpen.value = false;
  await load();
}

watch(
  officeDraftContent,
  () => {
    if (!officeEditorOpen.value || !officeEditorDirty.value) return;

    officeEditorSaveStatus.value = "unsaved";
    window.clearTimeout(officeEditorSaveTimer);
    officeEditorSaveTimer = window.setTimeout(() => {
      void saveOfficeDraft();
    }, 900);
  },
  { deep: true }
);

function openDocument(document) {
  previewDocument.value = document;
  documentPreviewLoading.value = true;
}

onMounted(() => {
  load();
  if (
    activeImport.value?.status === "queued" ||
    activeImport.value?.status === "processing"
  ) {
    startImportPolling();
  }
});

onBeforeUnmount(() => {
  window.clearInterval(importPollTimer);
  window.clearTimeout(officeEditorSaveTimer);
  loadRequestId += 1;
  importDetailsRequestId += 1;
  loadController?.abort();
  importDetailsController?.abort();
});
</script>

<template>
  <Teleport to="#billing-page-actions">
    <button
      type="button"
      class="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-4 py-2 text-sm font-bold dark:border-slate-700"
      :disabled="loading"
      @click="load"
    >
      <BillingSpinner v-if="loading" label="Cargando información" />
      {{ loading ? "Cargando…" : "Actualizar" }}
    </button>
  </Teleport>

  <div class="grid gap-6">
    <p
      v-if="error"
      role="alert"
      class="rounded-lg bg-red-50 px-4 py-3 text-sm font-semibold text-red-800 dark:bg-red-950/40 dark:text-red-200"
    >
      {{ error }}
    </p>
    <p
      v-if="success"
      role="status"
      class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200"
    >
      {{ success }}
    </p>

    <section v-if="page === 'dashboard'" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <template v-if="loading">
        <article
          v-for="card in 4"
          :key="`summary-${card}`"
          aria-hidden="true"
          class="grid gap-3 rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
        >
          <span
            class="h-4 w-2/3 animate-pulse rounded bg-slate-200 dark:bg-slate-700"
          ></span>
          <span
            class="h-8 w-1/3 animate-pulse rounded bg-slate-200 dark:bg-slate-700"
          ></span>
        </article>
        <section
          v-for="panel in 2"
          :key="`panel-${panel}`"
          aria-hidden="true"
          class="grid gap-3 rounded-xl border border-slate-200 bg-white p-5 xl:col-span-2 dark:border-slate-800 dark:bg-slate-900"
        >
          <span
            class="h-5 w-1/3 animate-pulse rounded bg-slate-200 dark:bg-slate-700"
          ></span>
          <span
            v-for="row in 3"
            :key="row"
            class="h-4 animate-pulse rounded bg-slate-100 dark:bg-slate-800"
          ></span>
        </section>
      </template>
      <template v-else>
        <article
          class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
        >
          <p class="text-sm text-slate-500 dark:text-slate-300">Órdenes de trabajo</p>
          <p class="mt-2 text-3xl font-bold">{{ dashboard?.work_orders_total ?? "—" }}</p>
        </article>
        <article
          class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
        >
          <p class="text-sm text-slate-500 dark:text-slate-300">
            Pendientes de consecutivo H
          </p>
          <p class="mt-2 text-3xl font-bold">
            {{ dashboard?.pending_office_records ?? "—" }}
          </p>
        </article>
        <article
          class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
        >
          <p class="text-sm text-slate-500 dark:text-slate-300">
            Registros con consecutivo
          </p>
          <p class="mt-2 text-3xl font-bold">{{ dashboard?.office_records ?? "—" }}</p>
        </article>
        <article
          class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
        >
          <p class="text-sm text-slate-500 dark:text-slate-300">Documentos generados</p>
          <p class="mt-2 text-3xl font-bold">
            {{
              (dashboard?.generated_offices ?? 0) + (dashboard?.generated_requests ?? 0)
            }}
          </p>
        </article>

        <section class="grid gap-4 xl:col-span-2">
          <div
            class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
          >
            <h2 class="mb-4 text-lg font-bold">Importaciones recientes</h2>
            <p v-if="!dashboard?.recent_imports?.length" class="text-sm text-slate-500">
              Aún no hay importaciones procesadas.
            </p>
            <ul v-else class="grid gap-3">
              <li
                v-for="item in dashboard.recent_imports"
                :key="item.id"
                class="flex flex-wrap justify-between gap-2 border-b border-slate-100 pb-3 last:border-0 dark:border-slate-800"
              >
                <span class="font-medium">{{ item.file_name }}</span>
                <span class="text-sm text-slate-500"
                  >{{ statusLabel(item.status) }} · {{ item.imported_rows }} filas
                  nuevas</span
                >
              </li>
            </ul>
          </div>
        </section>
        <section class="grid gap-4 xl:col-span-2">
          <div
            class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
          >
            <h2 class="mb-4 text-lg font-bold">Documentos recientes</h2>
            <p v-if="!dashboard?.recent_documents?.length" class="text-sm text-slate-500">
              Aún no hay documentos generados.
            </p>
            <ul v-else class="grid gap-3">
              <li
                v-for="item in dashboard.recent_documents"
                :key="item.id"
                class="flex flex-wrap justify-between gap-2 border-b border-slate-100 pb-3 last:border-0 dark:border-slate-800"
              >
                <span class="font-medium"
                  >{{ item.document_type === "oficio" ? "Oficio" : "Solicitud" }}
                  {{ item.office_sequence }}/{{ item.document_year }} · v{{
                    item.version
                  }}</span
                >
                <span class="text-sm text-slate-500">{{
                  formatDate(item.created_at)
                }}</span>
              </li>
            </ul>
          </div>
        </section>
      </template>
    </section>

    <section v-else-if="page === 'imports'" class="grid gap-5">
      <div
        class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
      >
        <h2 class="text-lg font-bold">Validar un libro de facturación</h2>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
          Se valida la estructura antes de cargar las órdenes. Los catálogos se procesan
          solo cuando el libro incluye sus hojas. El archivo original se conserva en
          almacenamiento privado.
        </p>
        <form
          class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end"
          @submit.prevent="previewWorkbook"
        >
          <label class="grid flex-1 gap-1 text-sm font-semibold">
            Archivo XLSX o XLSM (máximo 50 MB)
            <input
              type="file"
              accept=".xlsx,.xlsm"
              :disabled="!canImport || saving"
              class="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
              @change="importFile = $event.target.files?.[0] ?? null"
            />
          </label>
          <button
            type="submit"
            class="inline-flex items-center gap-2 rounded-lg bg-institution px-4 py-2.5 text-sm font-bold text-white disabled:opacity-50"
            :disabled="!canImport || !importFile || saving"
          >
            <BillingSpinner v-if="saving" label="Validando el archivo" />
            {{ saving ? "Validando…" : "Validar archivo" }}
          </button>
        </form>
        <p v-if="!canImport" class="mt-3 text-sm text-amber-700 dark:text-amber-300">
          Tu cuenta puede consultar importaciones, pero no tiene permiso para cargar
          archivos.
        </p>
      </div>

      <div
        v-if="preview"
        class="rounded-xl border border-institution/30 bg-white p-5 dark:bg-slate-900"
      >
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h2 class="text-lg font-bold">Vista previa: {{ preview.file_name }}</h2>
            <p class="text-sm text-slate-600 dark:text-slate-300">
              {{ preview.rows_detected }} filas OT detectadas ·
              {{ preview.duplicate_rows }} identificadores repetidos en la hoja.
            </p>
            <p
              v-if="preview.layout === 'matrix_ot'"
              class="mt-2 rounded-lg bg-blue-50 px-3 py-2 text-sm text-blue-800 dark:bg-blue-950/40 dark:text-blue-200"
            >
              Este archivo contiene solo la matriz de OT. Se cargarán las órdenes; los
              catálogos no cambiarán.
            </p>
          </div>
          <button
            type="button"
            class="inline-flex items-center gap-2 rounded-lg bg-institution px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
            :disabled="saving || !canImport"
            @click="confirmImport"
          >
            <BillingSpinner v-if="saving" label="Confirmando la importación" />
            {{ saving ? "Confirmando…" : "Confirmar importación" }}
          </button>
        </div>
        <p class="mt-3 text-xs text-slate-500">
          Las filas repetidas no se eliminan por número de OT: la importación solo omite
          una fila idéntica que ya se procesó.
        </p>
      </div>

      <div
        v-if="activeImport"
        class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
      >
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 class="flex items-center gap-2 text-lg font-bold">
              <BillingSpinner
                v-if="
                  importDetailsLoading ||
                  ['queued', 'processing'].includes(activeImport.status)
                "
                label="Consultando el estado de la importación"
              />
              Importación #{{ activeImport.id }} · {{ statusLabel(activeImport.status) }}
            </h2>
            <p class="text-sm text-slate-500">{{ activeImport.file_name }}</p>
          </div>
          <a
            v-if="activeImport.error_report_path"
            :href="`/api/billing/imports/${activeImport.id}/errors`"
            class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-700"
            >Descargar errores CSV</a
          >
        </div>
        <div class="mt-4 grid gap-3 sm:grid-cols-4">
          <p class="rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-950">
            Detectadas: <strong>{{ activeImport.rows_detected }}</strong>
          </p>
          <p class="rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-950">
            Procesadas: <strong>{{ activeImport.processed_rows }}</strong>
          </p>
          <p class="rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-950">
            Nuevas: <strong>{{ activeImport.imported_rows }}</strong>
          </p>
          <p class="rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-950">
            Errores: <strong>{{ activeImport.error_rows }}</strong>
          </p>
        </div>
        <p
          v-if="activeImport.failure_message"
          class="mt-3 text-sm font-semibold text-red-700 dark:text-red-300"
        >
          {{ activeImport.failure_message }}
        </p>
      </div>

      <section
        class="app-table-panel overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900"
      >
        <h2
          class="border-b border-slate-100 px-5 py-4 text-lg font-bold dark:border-slate-800"
        >
          Historial de importaciones
        </h2>
        <div class="overflow-x-auto">
          <table class="w-full min-w-[700px] text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-950">
              <tr>
                <th class="p-3">Archivo</th>
                <th class="p-3">Estado</th>
                <th class="p-3">Filas</th>
                <th class="p-3">Importadas</th>
                <th class="p-3">Errores</th>
                <th class="p-3">Fecha</th>
                <th class="p-3"></th>
              </tr>
            </thead>
            <tbody v-if="loading">
              <tr
                v-for="row in 5"
                :key="row"
                aria-hidden="true"
                class="border-t border-slate-100 dark:border-slate-800"
              >
                <td v-for="column in 7" :key="column" class="p-3">
                  <span
                    class="block h-4 animate-pulse rounded bg-slate-200 dark:bg-slate-700"
                    :class="column === 1 ? 'w-3/4' : 'w-1/2'"
                  ></span>
                </td>
              </tr>
            </tbody>
            <tbody v-else>
              <tr
                v-for="item in rows"
                :key="item.id"
                class="border-t border-slate-100 dark:border-slate-800"
              >
                <td class="p-3 font-medium">{{ item.file_name }}</td>
                <td class="p-3">{{ statusLabel(item.status) }}</td>
                <td class="p-3">{{ item.rows_detected }}</td>
                <td class="p-3">{{ item.imported_rows }}</td>
                <td class="p-3">{{ item.error_rows }}</td>
                <td class="p-3">{{ formatDate(item.created_at) }}</td>
                <td class="p-3">
                  <button
                    type="button"
                    class="font-semibold text-institution"
                    @click="
                      activeImport = item;
                      loadImport(item.id);
                    "
                  >
                    Ver avance
                  </button>
                </td>
              </tr>
              <tr v-if="!rows.length">
                <td colspan="7" class="p-6 text-center text-slate-500">
                  Sin importaciones todavía.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div
          v-if="loading"
          aria-hidden="true"
          class="h-12 animate-pulse border-t border-slate-100 bg-slate-50 dark:border-slate-800 dark:bg-slate-950"
        ></div>
        <BillingPagination
          v-else
          :current-page="currentPage"
          :last-page="pageCount"
          :total="totalRows"
          @change="goToPage"
        />
      </section>
    </section>

    <section v-else-if="page === 'work-orders' || page === 'records'" class="grid gap-4">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <label class="grid w-full max-w-xl gap-1 text-sm font-semibold">
          Buscar por OT, solicitud, RDC, placa o proveedor
          <input
            v-model="search"
            type="search"
            class="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
            @keydown.enter.prevent="searchRecords"
          />
        </label>
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold disabled:opacity-50 dark:border-slate-700"
          :disabled="loading"
          @click="searchRecords"
        >
          <BillingSpinner v-if="loading" label="Buscando órdenes" />
          {{ loading ? "Buscando…" : "Buscar" }}
        </button>
      </div>
      <p
        v-if="page === 'records'"
        class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
      >
        Cada # de OFICIO se captura una sola vez.
      </p>

      <section
        class="app-table-panel overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900"
      >
        <table
          class="w-full text-left text-sm"
          :class="page === 'records' ? 'min-w-[4200px]' : 'min-w-[1000px]'"
        >
          <thead class="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-950">
            <tr>
              <template v-if="page === 'records'">
                <th
                  v-for="column in recordColumns"
                  :key="column.label"
                  class="min-w-36 whitespace-normal p-3 leading-tight"
                >
                  {{ column.label }}
                </th>
                <th class="sticky right-0 min-w-32 bg-slate-50 p-3 dark:bg-slate-950">
                  ACCIONES
                </th>
              </template>
              <template v-else>
                <th class="p-3">OT / Solicitud</th>
                <th class="p-3">Placa</th>
                <th class="p-3">Vehículo</th>
                <th class="p-3">Taller</th>
                <th class="p-3">Importe</th>
              </template>
            </tr>
          </thead>
          <tbody v-if="loading">
            <tr
              v-for="row in 6"
              :key="row"
              aria-hidden="true"
              class="border-t border-slate-100 dark:border-slate-800"
            >
              <td v-for="column in workOrderColumnCount" :key="column" class="p-3">
                <span
                  class="block h-4 animate-pulse rounded bg-slate-200 dark:bg-slate-700"
                  :class="column === 1 ? 'w-3/4' : 'w-1/2'"
                ></span>
              </td>
            </tr>
          </tbody>
          <tbody v-else>
            <tr
              v-for="item in rows"
              :key="item.id"
              class="border-t border-slate-100 dark:border-slate-800"
            >
              <template v-if="page === 'records'">
                <td
                  v-for="column in recordColumns"
                  :key="column.label"
                  class="max-w-64 whitespace-normal break-words border-t border-slate-100 p-3 align-top dark:border-slate-800"
                  :class="
                    column.label.startsWith('CLAVE PRESUPUESTAL') ? 'break-all' : ''
                  "
                >
                  {{ column.value(item) }}
                </td>
                <td
                  class="sticky right-0 border-t border-slate-100 bg-white p-3 align-top dark:border-slate-800 dark:bg-slate-900"
                >
                  <button
                    v-if="canManageRecords"
                    type="button"
                    class="rounded-lg bg-institution px-3 py-2 text-xs font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="saving || hasOfficeSequence(item)"
                    @click="openWorkOrder(item)"
                  >
                    {{ hasOfficeSequence(item) ? "OFICIO capturado" : "Capturar OFICIO" }}
                  </button>
                </td>
              </template>
              <template v-else>
                <td class="p-3">
                  <strong>{{ item.work_order_number || "—" }}</strong
                  ><br /><span class="text-xs text-slate-500"
                    >Solicitud {{ item.request_number || "—" }} ·
                    {{ item.repair_type || item.repair_detail || "—" }}</span
                  >
                </td>
                <td class="p-3">{{ item.license_plate || "—" }}</td>
                <td class="p-3">
                  {{
                    [item.make, item.line, item.model].filter(Boolean).join(" ") || "—"
                  }}
                </td>
                <td class="p-3">{{ item.workshop_name || item.vendor_name || "—" }}</td>
                <td class="p-3">{{ formatMoney(item.total_amount) }}</td>
              </template>
            </tr>
            <tr v-if="!rows.length">
              <td :colspan="workOrderColumnCount" class="p-6 text-center text-slate-500">
                No hay órdenes de trabajo para mostrar. Importa primero un libro Excel.
              </td>
            </tr>
          </tbody>
        </table>
        <div
          v-if="loading"
          aria-hidden="true"
          class="h-12 animate-pulse border-t border-slate-100 bg-slate-50 dark:border-slate-800 dark:bg-slate-950"
        ></div>
        <BillingPagination
          v-else
          :current-page="currentPage"
          :last-page="pageCount"
          :total="totalRows"
          @change="goToPage"
        />
      </section>
    </section>

    <section v-else-if="page === 'catalogs'" class="grid gap-4">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <label class="grid gap-1 text-sm font-semibold">
          Catálogo
          <select
            v-model="selectedCatalog"
            :disabled="loading"
            class="min-w-60 rounded-lg border border-slate-300 px-3 py-2 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-950"
            @change="
              pageNumber = 1;
              load();
            "
          >
            <option v-for="(label, key) in catalogNames" :key="key" :value="key">
              {{ label }}
            </option>
          </select>
        </label>
        <div class="flex flex-wrap gap-2">
          <input
            v-model="search"
            type="search"
            placeholder="Buscar"
            :disabled="loading"
            class="rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:opacity-50 dark:border-slate-700 dark:bg-slate-950"
            @keydown.enter.prevent="
              pageNumber = 1;
              load();
            "
          />
          <button
            v-if="canManageCatalogs"
            type="button"
            class="rounded-lg bg-institution px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
            :disabled="saving"
            @click="openCatalogEntry()"
          >
            Agregar registro
          </button>
        </div>
      </div>
      <section
        class="app-table-panel overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900"
      >
        <table class="w-full min-w-[700px] text-left text-sm">
          <thead class="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-950">
            <tr>
              <th class="p-3">Código</th>
              <th class="p-3">Nombre / etiqueta</th>
              <th v-for="key in catalogAttributes" :key="key" class="p-3">{{ key }}</th>
              <th v-if="canManageCatalogs" class="p-3">Acciones</th>
            </tr>
          </thead>
          <tbody v-if="loading">
            <tr
              v-for="row in 5"
              :key="row"
              aria-hidden="true"
              class="border-t border-slate-100 dark:border-slate-800"
            >
              <td
                :colspan="2 + catalogAttributes.length + (canManageCatalogs ? 1 : 0)"
                class="p-3"
              >
                <div class="flex gap-4">
                  <span
                    class="h-4 w-1/4 animate-pulse rounded bg-slate-200 dark:bg-slate-700"
                  ></span
                  ><span
                    class="h-4 w-1/3 animate-pulse rounded bg-slate-100 dark:bg-slate-800"
                  ></span>
                </div>
              </td>
            </tr>
          </tbody>
          <tbody v-else>
            <tr
              v-for="entry in rows"
              :key="entry.id"
              class="border-t border-slate-100 dark:border-slate-800"
            >
              <td class="p-3">{{ entry.code || "—" }}</td>
              <td class="p-3">{{ entry.label || "—" }}</td>
              <td v-for="key in catalogAttributes" :key="key" class="p-3">
                {{ entry.attributes?.[key] || "—" }}
              </td>
              <td v-if="canManageCatalogs" class="flex gap-2 p-3">
                <button
                  type="button"
                  class="font-semibold text-institution"
                  @click="openCatalogEntry(entry)"
                >
                  Editar</button
                ><button
                  type="button"
                  class="font-semibold text-red-700 dark:text-red-300"
                  :disabled="saving"
                  @click="archiveCatalogEntry(entry)"
                >
                  Desactivar
                </button>
              </td>
            </tr>
            <tr v-if="!rows.length">
              <td
                :colspan="2 + catalogAttributes.length + (canManageCatalogs ? 1 : 0)"
                class="p-6 text-center text-slate-500"
              >
                El catálogo no tiene registros activos.
              </td>
            </tr>
          </tbody>
        </table>
        <div
          v-if="loading"
          aria-hidden="true"
          class="h-12 animate-pulse border-t border-slate-100 bg-slate-50 dark:border-slate-800 dark:bg-slate-950"
        ></div>
        <BillingPagination
          v-else
          :current-page="currentPage"
          :last-page="pageCount"
          :total="totalRows"
          @change="goToPage"
        />
      </section>
    </section>

    <section v-else-if="page === 'documents'" class="grid gap-5">
      <div
        class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
      >
        <div class="flex flex-wrap items-end justify-between gap-4">
          <label class="grid gap-1 text-sm font-semibold">
            Tipo de documento
            <select
              v-model="documentType"
              @change="changeDocumentType"
              class="min-w-56 rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950"
            >
              <option value="oficio">Oficio</option>
              <option value="solicitud">Solicitud de servicio</option>
            </select>
          </label>
          <button
            v-if="documentType === 'oficio'"
            type="button"
            class="inline-flex items-center gap-2 rounded-lg bg-institution px-4 py-2.5 text-sm font-bold text-white disabled:opacity-50"
            :disabled="
              !canGenerateDocuments ||
              officeEditorSaving ||
              !selectedRecords.length
            "
            @click="createOfficeDraft"
          >
            <BillingSpinner v-if="officeEditorSaving" label="Abriendo el editor del oficio" />
            {{ officeEditorSaving ? "Abriendo…" : "Editar OFICIO" }}
          </button>
          <button
            v-else
            type="button"
            class="inline-flex items-center gap-2 rounded-lg bg-institution px-4 py-2.5 text-sm font-bold text-white disabled:opacity-50"
            :disabled="
              !canGenerateDocuments ||
              saving ||
              !selectedRecords.length ||
              !requestDetailsComplete
            "
            @click="generateDocument"
          >
            <BillingSpinner v-if="saving" label="Generando la solicitud" />
            {{ saving ? "Generando…" : "Generar PDF" }}
          </button>
        </div>
        <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">
          Para un oficio selecciona registros con el mismo consecutivo manual. Para una
          solicitud selecciona una sola orden. Los consecutivos no se generan
          automáticamente.
        </p>
        <p
          v-if="!canGenerateDocuments"
          class="mt-2 text-sm text-amber-700 dark:text-amber-300"
        >
          Tu cuenta no tiene permiso para generar documentos.
        </p>
        <div
          v-if="documentType === 'solicitud' && selectedRecords.length"
          class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
        >
          <label class="grid gap-1 text-sm font-semibold">
            Fecha de Elaboración
            <input
              v-model="requestForm.elaboration_date"
              type="date"
              required
              class="rounded-lg border border-slate-300 px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950"
            />
          </label>
          <label class="grid gap-1 text-sm font-semibold">
            Factura
            <input
              v-model="requestForm.invoice_number"
              type="text"
              maxlength="120"
              required
              class="rounded-lg border border-slate-300 px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950"
            />
          </label>
          <label class="grid gap-1 text-sm font-semibold">
            Fecha Factura
            <input
              v-model="requestForm.invoice_date"
              type="date"
              required
              class="rounded-lg border border-slate-300 px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950"
            />
          </label>
          <label class="grid gap-1 text-sm font-semibold">
            Solicitante
            <input
              v-model="requestForm.applicant"
              type="text"
              maxlength="500"
              required
              class="rounded-lg border border-slate-300 px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950"
            />
          </label>
          <label class="grid gap-1 text-sm font-semibold">
            Kilometraje
            <input
              v-model="requestForm.manual_odometer"
              type="text"
              maxlength="80"
              required
              class="rounded-lg border border-slate-300 px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950"
            />
          </label>
        </div>
      </div>

      <section
        class="app-table-panel overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900"
      >
        <h2 class="border-b border-slate-100 px-5 py-4 text-lg font-bold dark:border-slate-800">
          Borradores editables
        </h2>
        <div class="overflow-x-auto">
          <table class="w-full min-w-[600px] text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-950">
              <tr>
                <th class="p-3">OFICIO</th>
                <th class="p-3">Registros</th>
                <th class="p-3">Último guardado</th>
                <th class="p-3">Origen</th>
                <th class="p-3">Acción</th>
              </tr>
            </thead>
            <tbody v-if="loading">
              <tr v-for="row in DOCUMENTS_PER_PAGE" :key="`draft-${row}`" class="border-t border-slate-100 dark:border-slate-800">
                <td v-for="column in 5" :key="column" class="p-3">
                  <span class="block h-4 animate-pulse rounded bg-slate-200 dark:bg-slate-700"></span>
                </td>
              </tr>
            </tbody>
            <tbody v-else>
              <tr
                v-for="draft in officeDrafts"
                :key="draft.id"
                class="border-t border-slate-100 dark:border-slate-800"
              >
                <td class="p-3">{{ draft.office_sequence }}/{{ draft.document_year }}</td>
                <td class="p-3">{{ draft.records_count }}</td>
                <td class="p-3">{{ formatDate(draft.updated_at) }}</td>
                <td class="p-3">
                  {{ draft.source_document ? `Versión ${draft.source_document.version}` : "Nuevo oficio" }}
                </td>
                <td class="p-3">
                  <button
                    v-if="canGenerateDocuments"
                    type="button"
                    class="font-semibold text-institution disabled:opacity-50"
                    :disabled="officeEditorSaving"
                    @click="resumeOfficeDraft(draft.id)"
                  >
                    Reabrir editor
                  </button>
                </td>
              </tr>
              <tr v-if="!officeDrafts.length">
                <td colspan="5" class="p-6 text-center text-slate-500">
                  No hay borradores editables guardados.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section
        class="app-table-panel overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900"
      >
        <div
          class="flex flex-wrap items-end justify-between gap-3 border-b border-slate-100 p-5 dark:border-slate-800"
        >
          <h2 class="text-lg font-bold">Registros disponibles</h2>
          <label class="grid gap-1 text-xs font-semibold"
            >Buscar OT, placa u OFICIO
            <input
              v-model="documentSearch"
              type="search"
              :disabled="loading"
              class="rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:opacity-50 dark:border-slate-700 dark:bg-slate-950"
              @keydown.enter.prevent="searchAvailableRecords"
            />
          </label>
          <button
            type="button"
            class="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold disabled:opacity-50 dark:border-slate-700"
            :disabled="loading"
            @click="searchAvailableRecords"
          >
            <BillingSpinner v-if="loading" label="Buscando registros" />
            {{ loading ? "Buscando…" : "Buscar" }}
          </button>
        </div>
        <table class="w-full min-w-[800px] text-left text-sm">
          <thead class="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-950">
            <tr>
              <th class="p-3"></th>
              <th class="p-3">OT</th>
              <th class="p-3">Placa / taller</th>
              <th class="p-3">OFICIO</th>
              <th class="p-3">Factura</th>
            </tr>
          </thead>
          <tbody v-if="loading">
            <tr
              v-for="row in AVAILABLE_RECORDS_PER_PAGE"
              :key="row"
              aria-hidden="true"
              class="border-t border-slate-100 dark:border-slate-800"
            >
              <td v-for="column in 5" :key="column" class="p-3">
                <span
                  class="block h-4 animate-pulse rounded bg-slate-200 dark:bg-slate-700"
                  :class="column === 1 ? 'w-4' : 'w-2/3'"
                ></span>
              </td>
            </tr>
          </tbody>
          <tbody v-else>
            <tr
              v-for="record in availableRecords"
              :key="record.id"
              class="border-t border-slate-100 dark:border-slate-800"
            >
              <td class="p-3">
                <input
                  type="checkbox"
                  :checked="selectedRecords.includes(record.id)"
                  :disabled="
                    !canGenerateDocuments ||
                    (documentType === 'solicitud' &&
                      selectedRecords.length > 0 &&
                      !selectedRecords.includes(record.id))
                  "
                  :aria-label="`Seleccionar ${recordLabel(record)}`"
                  @change="toggleRecord(record.id, record)"
                />
              </td>
              <td class="p-3">{{ record.work_order?.work_order_number || "—" }}</td>
              <td class="p-3">
                {{ record.work_order?.license_plate || "—" }} ·
                {{ record.work_order?.workshop_name || "—" }}
              </td>
              <td class="p-3">{{ record.office_sequence || "—" }}</td>
              <td class="p-3">{{ record.invoice_number || "—" }}</td>
            </tr>
            <tr v-if="!availableRecords.length">
              <td colspan="5" class="p-6 text-center text-slate-500">
                Captura el OFICIO antes de generar documentos.
              </td>
            </tr>
          </tbody>
        </table>
        <div
          v-if="loading"
          aria-hidden="true"
          class="h-12 animate-pulse border-t border-slate-100 bg-slate-50 dark:border-slate-800 dark:bg-slate-950"
        ></div>
        <BillingPagination
          v-else
          :current-page="currentRecordPage"
          :last-page="recordPageCount"
          :total="totalAvailableRecords"
          @change="goToRecordPage"
        />
      </section>

      <section
        class="app-table-panel overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900"
      >
        <h2
          class="border-b border-slate-100 px-5 py-4 text-lg font-bold dark:border-slate-800"
        >
          Historial y versiones
        </h2>
        <table class="w-full min-w-[800px] text-left text-sm">
          <thead class="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-950">
            <tr>
              <th class="p-3">Documento</th>
              <th class="p-3">OFICIO</th>
              <th class="p-3">Versión</th>
              <th class="p-3">Generado por</th>
              <th class="p-3">Fecha</th>
              <th class="p-3">Acciones</th>
            </tr>
          </thead>
          <tbody v-if="loading">
            <tr
              v-for="row in DOCUMENTS_PER_PAGE"
              :key="row"
              aria-hidden="true"
              class="border-t border-slate-100 dark:border-slate-800"
            >
              <td v-for="column in 6" :key="column" class="p-3">
                <span
                  class="block h-4 animate-pulse rounded bg-slate-200 dark:bg-slate-700"
                  :class="column === 1 ? 'w-3/4' : 'w-1/2'"
                ></span>
              </td>
            </tr>
          </tbody>
          <tbody v-else>
            <tr
              v-for="document in rows"
              :key="document.id"
              class="border-t border-slate-100 dark:border-slate-800"
            >
              <td class="p-3">
                {{ document.document_type === "oficio" ? "Oficio" : "Solicitud" }}
              </td>
              <td class="p-3">
                {{
                  document.settings?.office_number ||
                  `${document.office_sequence}/${document.document_year}`
                }}
              </td>
              <td class="p-3">v{{ document.version }}</td>
              <td class="p-3">{{ document.user?.name || "—" }}</td>
              <td class="p-3">{{ formatDate(document.created_at) }}</td>
              <td class="flex flex-wrap gap-3 p-3">
                <button
                  type="button"
                  class="font-semibold text-institution"
                  @click="openDocument(document)"
                >
                  Vista previa</button
                ><button
                  v-if="document.document_type === 'oficio' && canGenerateDocuments"
                  type="button"
                  class="font-semibold text-institution"
                  @click="editOfficeDocument(document.id)"
                >
                  Editar</button
                ><a
                  :href="`/api/billing/documents/${document.id}/download`"
                  class="font-semibold text-institution"
                  >Descargar</a
                >
              </td>
            </tr>
            <tr v-if="!rows.length">
              <td colspan="6" class="p-6 text-center text-slate-500">
                No hay documentos en el historial.
              </td>
            </tr>
          </tbody>
        </table>
        <div
          v-if="loading"
          aria-hidden="true"
          class="h-12 animate-pulse border-t border-slate-100 bg-slate-50 dark:border-slate-800 dark:bg-slate-950"
        ></div>
        <BillingPagination
          v-else
          :current-page="currentPage"
          :last-page="pageCount"
          :total="totalRows"
          @change="goToPage"
        />
      </section>
    </section>

    <div
      v-if="catalogDialogOpen"
      class="fixed inset-0 z-50 grid place-items-center bg-slate-950/50 p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="catalog-dialog-title"
      @click.self="!saving && (catalogDialogOpen = false)"
    >
      <section
        class="grid max-h-[90vh] w-full max-w-3xl gap-4 overflow-y-auto rounded-xl bg-white p-5 dark:bg-slate-900"
        :aria-busy="saving"
      >
        <div class="grid gap-1">
          <h2 id="catalog-dialog-title" class="text-xl font-bold">
            {{
              editCatalogEntry
                ? "Editar registro de catálogo"
                : "Nuevo registro de catálogo"
            }}
          </h2>
          <p class="text-sm text-slate-600 dark:text-slate-300">
            Completa los datos en los campos.
          </p>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="grid gap-1 text-sm font-semibold">
            Código o abreviación
            <input
              v-model="entryForm.code"
              :disabled="saving"
              autocomplete="off"
              class="rounded-lg border border-slate-300 px-3 py-2 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-950"
            />
          </label>
          <label class="grid gap-1 text-sm font-semibold">
            Nombre o etiqueta
            <input
              v-model="entryForm.label"
              :disabled="saving"
              autocomplete="off"
              class="rounded-lg border border-slate-300 px-3 py-2 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-950"
            />
          </label>
        </div>

        <section
          class="grid gap-3 rounded-xl border border-slate-200 p-4 dark:border-slate-700"
        >
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="grid gap-1">
              <h3 class="font-bold">Información adicional</h3>
              <p class="text-sm text-slate-600 dark:text-slate-300">
                Agrega cada dato como un campo sencillo, por ejemplo “Región” y “Norte”.
              </p>
            </div>
            <button
              type="button"
              class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold disabled:opacity-50 dark:border-slate-700"
              :disabled="saving || attributeRows.length >= 30"
              @click="addCatalogAttribute"
            >
              Agregar campo
            </button>
          </div>

          <p
            v-if="!attributeRows.length"
            class="rounded-lg bg-slate-50 p-3 text-sm text-slate-600 dark:bg-slate-950 dark:text-slate-300"
          >
            No hay campos adicionales. Puedes agregar uno o guardar solo el código y el
            nombre.
          </p>
          <div
            v-for="(attribute, index) in attributeRows"
            :key="attribute.id"
            class="grid gap-3 rounded-lg bg-slate-50 p-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)_auto] dark:bg-slate-950"
          >
            <label class="grid gap-1 text-sm font-semibold">
              Nombre del campo {{ index + 1 }}
              <input
                v-model="attribute.key"
                :disabled="saving"
                autocomplete="off"
                placeholder="Ej. Región"
                class="min-w-0 rounded-lg border border-slate-300 bg-white px-3 py-2 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-900"
              />
            </label>
            <label class="grid gap-1 text-sm font-semibold">
              Valor
              <input
                v-model="attribute.value"
                :disabled="saving"
                autocomplete="off"
                placeholder="Ej. Norte"
                class="min-w-0 rounded-lg border border-slate-300 bg-white px-3 py-2 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-900"
              />
            </label>
            <button
              type="button"
              class="self-end rounded-lg px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50 disabled:opacity-50 dark:text-red-300 dark:hover:bg-red-950/40"
              :disabled="saving"
              :aria-label="`Quitar campo ${index + 1}`"
              @click="removeCatalogAttribute(attribute.id)"
            >
              Quitar
            </button>
          </div>
          <p class="text-xs text-slate-500 dark:text-slate-400">
            {{ attributeRows.length }} de 30 campos
          </p>
        </section>

        <p
          v-if="catalogDialogError"
          role="alert"
          class="rounded-lg bg-red-50 px-4 py-3 text-sm font-semibold text-red-800 dark:bg-red-950/40 dark:text-red-200"
        >
          {{ catalogDialogError }}
        </p>
        <div class="flex flex-wrap justify-end gap-2">
          <button
            type="button"
            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold disabled:opacity-50 dark:border-slate-700"
            :disabled="saving"
            @click="catalogDialogOpen = false"
          >
            Cancelar
          </button>
          <button
            type="button"
            class="inline-flex items-center gap-2 rounded-lg bg-institution px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
            :disabled="saving"
            @click="saveCatalogEntry"
          >
            <BillingSpinner v-if="saving" label="Guardando el registro" />
            {{ saving ? "Guardando…" : "Guardar cambios" }}
          </button>
        </div>
      </section>
    </div>

    <div
      v-if="editWorkOrder"
      class="fixed inset-0 z-50 grid place-items-center bg-slate-950/50 p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="record-dialog-title"
      @click.self="closeWorkOrder"
    >
      <form
        class="grid max-h-[90vh] w-full max-w-2xl gap-4 overflow-y-auto rounded-xl bg-white p-5 dark:bg-slate-900"
        @submit.prevent="saveRecord"
      >
        <div>
          <h2 id="record-dialog-title" class="text-xl font-bold">Capturar OFICIO</h2>
          <p class="text-sm text-slate-500">
            OT {{ editWorkOrder.work_order_number }} · {{ editWorkOrder.license_plate }}
          </p>
        </div>
        <div class="flex items-center justify-between gap-3">
          <button
            type="button"
            class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold disabled:opacity-50 dark:border-slate-700"
            :disabled="saving || pendingNavigationLoading"
            @click="navigatePending('previous')"
          >
            Anterior pendiente
          </button>
          <span class="inline-flex items-center gap-2 text-center text-xs text-slate-500">
            <BillingSpinner
              v-if="pendingNavigationLoading"
              label="Buscando otra orden pendiente"
            />
            {{ pendingNavigationLoading ? "Buscando…" : "Solo órdenes sin OFICIO" }}
          </span>
          <button
            type="button"
            class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold disabled:opacity-50 dark:border-slate-700"
            :disabled="saving || pendingNavigationLoading"
            @click="navigatePending('next')"
          >
            Siguiente pendiente
          </button>
        </div>
        <p
          class="rounded-lg bg-sky-50 p-3 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-200"
        >
          {{ padronStatusMessage(editWorkOrder.padron_match_status) }}
        </p>
        <div class="grid gap-3 sm:grid-cols-2">
          <p class="grid gap-1 text-sm font-semibold">
            Folio automático
            <span
              class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-950"
            >
              {{ editWorkOrder.folio || "—" }}
            </span>
          </p>
          <label class="grid gap-1 text-sm font-semibold">
            OFICIO
            <input
              v-model="recordForm.office_sequence"
              inputmode="numeric"
              maxlength="40"
              required
              autofocus
              class="rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950"
          /></label>
        </div>
        <div class="flex flex-wrap justify-end gap-2">
          <button
            type="button"
            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold disabled:opacity-50 dark:border-slate-700"
            :disabled="saving"
            @click="closeWorkOrder"
          >
            Cerrar
          </button>
          <button
            type="submit"
            class="inline-flex items-center gap-2 rounded-lg bg-institution px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
            :disabled="saving || pendingNavigationLoading"
          >
            <BillingSpinner v-if="saving" label="Guardando el OFICIO" />
            {{ saving ? "Guardando…" : "Guardar OFICIO y continuar" }}
          </button>
        </div>
      </form>
    </div>

    <div
      v-if="officeEditorOpen"
      class="fixed inset-0 z-[70] bg-slate-950/70 p-2 sm:p-4"
      role="dialog"
      aria-modal="true"
      aria-label="Editor visual del oficio"
    >
      <OficioVisualEditor
        v-model="officeDraftContent"
        class="h-full"
        :saving="officeEditorSaving"
        :is-dirty="officeEditorDirty"
        :save-status="officeEditorSaveStatus"
        :save-error="error"
        @save="saveOfficeDraft"
        @publish="publishOfficeDraft"
        @close="closeOfficeEditor"
      />
    </div>

    <div
      v-if="previewDocument"
      class="fixed inset-0 z-50 grid place-items-center bg-slate-950/60 p-3 sm:p-6"
      role="dialog"
      aria-modal="true"
      aria-labelledby="document-preview-title"
      @click.self="previewDocument = null"
    >
      <section
        class="grid h-[90vh] w-full max-w-6xl grid-rows-[auto_1fr] overflow-hidden rounded-xl bg-white dark:bg-slate-900"
      >
        <div
          class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4 dark:border-slate-800"
        >
          <h2 id="document-preview-title" class="font-bold">
            {{ previewDocument.document_type === "oficio" ? "Oficio" : "Solicitud" }}
            {{
              previewDocument.settings?.office_number ||
              `${previewDocument.office_sequence}/${previewDocument.document_year}`
            }}
            · v{{ previewDocument.version }}
          </h2>
          <div class="flex items-center gap-3">
            <a
              :href="`/api/billing/documents/${previewDocument.id}/download`"
              class="font-semibold text-institution"
              >Descargar</a
            ><button
              type="button"
              class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700"
              @click="
                previewDocument = null;
                documentPreviewLoading = false;
              "
            >
              Cerrar
            </button>
          </div>
        </div>
        <div class="relative h-full">
          <div
            v-if="documentPreviewLoading"
            class="absolute inset-0 z-10 grid place-items-center bg-white/90 dark:bg-slate-900/90"
          >
            <div
              class="flex items-center gap-3 rounded-xl bg-white p-4 text-sm font-semibold shadow dark:bg-slate-800"
            >
              <BillingSpinner label="Cargando vista previa" />
              Cargando vista previa del documento…
            </div>
          </div>
          <iframe
            :src="`/api/billing/documents/${previewDocument.id}/pdf`"
            title="Vista previa del documento PDF"
            class="h-full w-full"
            @load="documentPreviewLoading = false"
          ></iframe>
        </div>
      </section>
    </div>
  </div>
</template>
