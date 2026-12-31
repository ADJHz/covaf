<?php

namespace App\Http\Controllers\Api\Billing;

use App\Http\Controllers\Controller;
use App\Models\BillingDocument;
use App\Models\BillingDocumentDraft;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\BillingDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BillingDocumentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'document_type' => ['sometimes', 'string', Rule::in(['oficio', 'solicitud'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $documents = BillingDocument::query()
            ->with('user:id,name')
            ->withCount('records')
            ->when(
                isset($validated['document_type']),
                fn ($query) => $query->where('document_type', $validated['document_type']),
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 20);

        return response()->json(['data' => $documents]);
    }

    public function indexDrafts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $drafts = BillingDocumentDraft::query()
            ->select([
                'id',
                'user_id',
                'source_document_id',
                'office_sequence',
                'document_year',
                'created_at',
                'updated_at',
            ])
            ->where('user_id', $user->id)
            ->with('sourceDocument:id,version')
            ->withCount('records')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 20);

        return response()->json(['data' => $drafts]);
    }

    public function store(
        Request $request,
        BillingDocumentService $documents,
        ActivityLogger $audit,
    ): JsonResponse {
        $validated = $request->validate([
            'document_type' => ['required', 'string', Rule::in(['oficio', 'solicitud'])],
            'billing_record_ids' => ['required', 'array', 'min:1', 'max:100'],
            'billing_record_ids.*' => ['required', 'integer', 'distinct', 'exists:billing_records,id'],
            'elaboration_date' => ['exclude_unless:document_type,solicitud', 'required', 'date_format:Y-m-d'],
            'invoice_number' => ['exclude_unless:document_type,solicitud', 'required', 'string', 'max:120'],
            'invoice_date' => ['exclude_unless:document_type,solicitud', 'required', 'date_format:Y-m-d'],
            'applicant' => ['exclude_unless:document_type,solicitud', 'required', 'string', 'max:500'],
            'manual_odometer' => ['exclude_unless:document_type,solicitud', 'required', 'string', 'max:80'],
        ], [
            'elaboration_date.required' => 'Captura la Fecha de Elaboración.',
            'elaboration_date.date_format' => 'La Fecha de Elaboración no tiene un formato válido.',
            'invoice_number.required' => 'Captura la Factura.',
            'invoice_date.required' => 'Captura la Fecha Factura.',
            'invoice_date.date_format' => 'La Fecha Factura no tiene un formato válido.',
            'applicant.required' => 'Captura el Solicitante.',
            'manual_odometer.required' => 'Captura el Kilometraje.',
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $requestDetails = $validated['document_type'] === 'solicitud'
            ? [
                'elaboration_date' => $validated['elaboration_date'],
                'invoice_number' => $validated['invoice_number'],
                'invoice_date' => $validated['invoice_date'],
                'applicant' => $validated['applicant'],
                'manual_odometer' => $validated['manual_odometer'],
            ]
            : null;
        $document = $documents->generate(
            $validated['document_type'],
            $validated['billing_record_ids'],
            $user,
            $requestDetails,
        );
        $audit->log(
            'billing.document.generated',
            $document,
            null,
            $this->auditDocumentValues($document),
            $request,
        );

        return response()->json(['data' => $document->load('user:id,name')], 201);
    }

    public function storeDraft(Request $request, BillingDocumentService $documents): JsonResponse
    {
        $validated = $request->validate([
            'billing_record_ids' => ['required', 'array', 'min:1', 'max:100'],
            'billing_record_ids.*' => ['required', 'integer', 'distinct', 'exists:billing_records,id'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $draft = $documents->createDraft($validated['billing_record_ids'], $user);

        return response()->json(['data' => $draft->only(['id', 'content'])], 201);
    }

    public function showDraft(Request $request, int $draft, BillingDocumentService $documents): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $ownedDraft = $documents->ownedDraft($draft, $user);

        return response()->json(['data' => $ownedDraft->only(['id', 'content'])]);
    }

    public function updateDraft(Request $request, int $draft, BillingDocumentService $documents): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $content = $request->input('content', $request->all());

        $updatedDraft = $documents->updateDraft($draft, $user, $content);

        return response()->json(['data' => $updatedDraft->only(['id', 'content'])]);
    }

    public function publishDraft(
        Request $request,
        int $draft,
        BillingDocumentService $documents,
        ActivityLogger $audit,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $document = $documents->publishDraft($draft, $user);
        $audit->log(
            'billing.document.generated',
            $document,
            null,
            $this->auditDocumentValues($document),
            $request,
        );

        return response()->json(['data' => $document->load('user:id,name')], 201);
    }

    public function createDraftFromDocument(
        Request $request,
        BillingDocument $billingDocument,
        BillingDocumentService $documents,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $draft = $documents->createDraftFromDocument($billingDocument, $user);

        return response()->json(['data' => $draft->only(['id', 'content'])], 201);
    }

    public function pdf(BillingDocument $billingDocument): BinaryFileResponse
    {
        abort_unless(Storage::disk('local')->exists($billingDocument->pdf_path), 404);

        return response()->file(
            Storage::disk('local')->path($billingDocument->pdf_path),
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$this->fileName($billingDocument).'"',
            ],
        );
    }

    public function download(
        Request $request,
        BillingDocument $billingDocument,
        ActivityLogger $audit,
    ): StreamedResponse {
        abort_unless(Storage::disk('local')->exists($billingDocument->pdf_path), 404);

        $audit->log(
            'billing.document.downloaded',
            $billingDocument,
            null,
            $this->auditDocumentValues($billingDocument),
            $request,
        );

        return Storage::disk('local')->download(
            $billingDocument->pdf_path,
            $this->fileName($billingDocument),
            ['Content-Type' => 'application/pdf'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function auditDocumentValues(BillingDocument $document): array
    {
        return $document->only(['document_type', 'office_sequence', 'document_year', 'version']);
    }

    private function fileName(BillingDocument $document): string
    {
        return "{$document->document_type}-{$document->office_sequence}-{$document->document_year}-v{$document->version}.pdf";
    }
}
