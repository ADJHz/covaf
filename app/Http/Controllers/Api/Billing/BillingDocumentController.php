<?php

namespace App\Http\Controllers\Api\Billing;

use App\Http\Controllers\Controller;
use App\Models\BillingDocument;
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

    public function store(
        Request $request,
        BillingDocumentService $documents,
        ActivityLogger $audit,
    ): JsonResponse {
        $validated = $request->validate([
            'document_type' => ['required', 'string', Rule::in(['oficio', 'solicitud'])],
            'billing_record_ids' => ['required', 'array', 'min:1', 'max:100'],
            'billing_record_ids.*' => ['required', 'integer', 'distinct', 'exists:billing_records,id'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $document = $documents->generate(
            $validated['document_type'],
            $validated['billing_record_ids'],
            $user,
        );
        $audit->log(
            'billing.document.generated',
            $document,
            null,
            $document->only(['document_type', 'office_sequence', 'document_year', 'version']),
            $request,
        );

        return response()->json(['data' => $document->load('user:id,name')], 201);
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

    public function download(BillingDocument $billingDocument): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($billingDocument->pdf_path), 404);

        return Storage::disk('local')->download(
            $billingDocument->pdf_path,
            $this->fileName($billingDocument),
            ['Content-Type' => 'application/pdf'],
        );
    }

    private function fileName(BillingDocument $document): string
    {
        return "{$document->document_type}-{$document->office_sequence}-{$document->document_year}-v{$document->version}.pdf";
    }
}
