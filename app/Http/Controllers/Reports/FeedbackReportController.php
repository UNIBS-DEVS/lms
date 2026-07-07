<?php

namespace App\Http\Controllers\Reports;

use App\Exports\FeedbackReportExport;
use App\Http\Controllers\Controller;
use App\Mail\FeedbackReportMail;
use App\Models\Batch;
use App\Models\BatchFbSummary;
use App\Services\EmailService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

class FeedbackReportController extends Controller
{

    public function index(Request $request)
    {
        $user = Auth::user();

        $batches = $this->getUserBatches($user);

        // dd($user);
        return view('reports.feedback.index', compact('batches'));
    }

    /**
     * Base Query for all filters
     */

    // private function filteredQuery(Request $request)
    // {
    //     $user = Auth::user();

    //     $query = BatchFbSummary::query()
    //         ->with([
    //             'batch:id,name',
    //             'trainer:id,name',
    //             'learner:id,name',
    //             'details'
    //         ]);

    //     // Batch filter
    //     if ($request->filled('batch_id')) {
    //         $query->where('batch_id', $request->batch_id);
    //     }

    //     /**
    //      * ROLE-BASED ACCESS CONTROL
    //      */
    //     if ($user->role === 'trainer') {

    //         // Only trainer's batches
    //         $query->whereHas('batch.trainers', function ($q) use ($user) {
    //             $q->where('trainer_id', $user->id);
    //         });

    //         // Trainer sees learner feedback
    //         // $query->where('type', 'learner');


    //     } elseif ($user->role === 'learner') {

    //         // Only learner's batches
    //         $query->whereHas('batch.learners', function ($q) use ($user) {
    //             $q->where('learner_id', $user->id);
    //         });

    //         // Learner sees trainer feedback of their batches
    //         $query->where('type', 'trainer');
    //     } else {

    //         // Admin filter
    //         if ($request->filled('type')) {
    //             $query->where('type', $request->type);
    //         }
    //     }

    //     if ($request->filled('type')) {
    //         $query->where('type', $request->type);
    //     }

    //     return $query->latest('created_at');
    // }


    private function filteredQuery(Request $request)
    {
        $user = Auth::user();

        $query = BatchFbSummary::query()
            ->with([
                'batch:id,name',
                'trainer:id,name',
                'learner:id,name',
                'details'
            ]);

        if ($request->filled('batch_id')) {
            $query->where('batch_id', $request->batch_id);
        }

        if ($user->role === 'trainer') {

            $query->whereHas('batch.trainers', function ($q) use ($user) {
                $q->where('trainer_id', $user->id);
            });

            $query->where('type', 'learner')
                ->where('trainer_id', $user->id);
        } elseif ($user->role === 'learner') {

            $query->whereHas('batch.learners', function ($q) use ($user) {
                $q->where('learner_id', $user->id);
            });

            $query->where('type', 'trainer')
                ->where('submitted_by', $user->id);
        } else {

            if ($request->filled('type')) {
                $query->where('type', $request->type);
            }
        }

        return $query->latest('created_at');
    }


    /**
     * AJAX Filter
     */
    public function filter(Request $request)
    {

        $summaries = $this->filteredQuery($request)->get();

        $data = $summaries->map(function ($s) {

            $categories = $s->details
                ->pluck('category')
                ->filter()
                ->unique()
                ->values()
                ->toArray();

            return [
                'id' => $s->id,
                'learner' => $s->learner->name ?? '-',
                'trainer' => $s->trainer->name ?? '-',
                'categories' => $categories,
                'avg_score' => number_format($s->avg_score ?? 0, 1),
                'date' => optional($s->created_at)->format('d M Y'),
            ];
        });

        return response()->json([

            'data' => $data,

            'summary' => [

                'total' => $summaries->count(),

                'trainer' => $summaries->where('type', 'trainer')->count(),

                'learner' => $summaries->where('type', 'learner')->count(),

                'avg_score' => round($summaries->avg('avg_score'), 2)

            ]

        ]);
    }

    /**
     * Get User Batches
     */
    private function getUserBatches($user)
    {
        if ($user->role === 'admin') {
            return Batch::orderBy('name')->get();
        }

        if ($user->role === 'trainer') {
            return Batch::whereHas('trainers', function ($q) use ($user) {
                $q->where('trainer_id', $user->id);
            })->orderBy('name')->get();
        }

        // ✅ FIX FOR LEARNER
        if ($user->role === 'learner') {
            return Batch::whereHas('learners', function ($q) use ($user) {
                $q->where('learner_id', $user->id);
            })->orderBy('name')->get();
        }

        return collect(); // fallback
    }

    /**
     * Export Excel
     */
    public function exportExcel(Request $request)
    {
        $user = Auth::user();

        $summaries = $this->filteredQuery($request)->get();

        if ($summaries->isEmpty()) {
            return back()->with('error', 'No data available for export.');
        }

        $batchName = $summaries->first()?->batch?->name ?? 'Batch';
        $feedbackType = $request->type ?? 'all';

        // ✅ Generate Excel file (RAW)
        $excelContent = Excel::raw(
            new FeedbackReportExport($summaries),
            \Maatwebsite\Excel\Excel::XLSX
        );

        // ✅ Email HTML
        $html = view('emails.feedback-report', ['user' => $user])->render();

        // ✅ Send Email (LIKE QUIZ REPORT)
        if (!empty($user->email)) {
            try {
                app(\App\Services\EmailService::class)->send(
                    $user->email,
                    'Feedback Report (Excel)',
                    $html,
                    [[
                        'name' => 'feedback-report.xlsx',
                        'content' => $excelContent,
                        'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                    ]]
                );
            } catch (\Exception $e) {
                Log::error('Feedback Excel Email Failed: ' . $e->getMessage());
            }
        }

        // ✅ Download
        return Excel::download(
            new FeedbackReportExport($summaries),
            'feedback-report-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    /**
     * Export PDF
     */
    public function exportPdf(Request $request, EmailService $emailService)
    {
        $user = Auth::user();

        $summaries = $this->filteredQuery($request)->get();

        if ($summaries->isEmpty()) {
            return back()->with('error', 'No data available.');
        }

        $batchName = $summaries->first()?->batch?->name ?? 'All Batches';
        $feedbackType = $request->type ?? 'All';

        // ✅ FORMAT DATA (SAME STYLE AS ATTENDANCE)
        $data = $summaries->map(function ($s) {
            return [
                'batch' => $s->batch->name ?? '-',
                'learner' => $s->learner->name ?? '-',
                'trainer' => $s->trainer->name ?? '-',
                'type' => ucfirst($s->type ?? '-'),
                'categories' => $s->details
                    ->pluck('category')
                    ->filter()
                    ->unique()
                    ->implode(', ') ?: '-',
                'avg_score' => $s->avg_score
                    ? round(($s->avg_score / 5) * 100) . '%'
                    : '-',
                'date' => $s->created_at
                    ? $s->created_at->format('d M Y H:i')
                    : '-',
            ];
        });

        // ✅ LOAD PDF
        $pdf = Pdf::loadView('reports.feedback.pdf', [
            'summaries' => $data,
            'batchName' => $batchName,
            'feedbackType' => $feedbackType
        ])->setPaper('a4', 'landscape');

        // ✅ UNIQUE FILE NAME
        $fileName = 'feedback-report-' . time() . '.pdf';
        $filePath = storage_path('app/temp/' . $fileName);

        // ✅ ENSURE DIRECTORY EXISTS
        if (!file_exists(storage_path('app/temp'))) {
            mkdir(storage_path('app/temp'), 0777, true);
        }

        // ✅ SAVE FILE
        file_put_contents($filePath, $pdf->output());

        // ✅ EMAIL HTML
        $html = view('emails.feedback-report', ['user' => $user])->render();

        // ✅ SEND EMAIL WITH FILE PATH (IMPORTANT)
        try {
            if (!empty($user->email)) {
                $emailService->send(
                    $user->email,
                    'Feedback Report (PDF)',
                    $html,
                    [[
                        'path' => $filePath,
                        'name' => $fileName,
                        'mime' => 'application/pdf'
                    ]]
                );
            }
        } catch (\Exception $e) {
            Log::error('Feedback PDF Email Failed: ' . $e->getMessage());
        }

        // ✅ DOWNLOAD + AUTO DELETE
        return response()->download($filePath)->deleteFileAfterSend(true);
    }

    public function details($id)
    {
        $summary = BatchFbSummary::with('details')->findOrFail($id);

        $details = $summary->details->map(function ($d) {
            return [
                'question' => $d->question,
                'score' => $d->score
            ];
        });

        return response()->json($details);
    }
}
