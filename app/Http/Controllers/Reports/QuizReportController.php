<?php

namespace App\Http\Controllers\Reports;

use App\Exports\QuizReportExport;
use App\Http\Controllers\Controller;
use App\Mail\QuizReportMail;
use App\Models\Batch;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

class QuizReportController extends Controller
{

    public function index(Request $request)
    {
        $user = Auth::user();

        // dd($user);

        if ($user->role === 'admin') {
            $batches = Batch::orderBy('name')->get();
        } elseif ($user->role === 'trainer') {
            $batches = Batch::whereHas('trainers', fn($q) => $q->where('trainer_id', $user->id))
                ->orderBy('name')
                ->get();
        } elseif ($user->role === 'learner') {
            $batches = Batch::whereHas('learners', fn($q) => $q->where('learner_id', $user->id))
                ->orderBy('name')
                ->get();
        } else {
            $batches = Batch::where('customer_id', $user->id)
                ->orderBy('name')
                ->get();
        }

        return view('reports.quiz.index', [
            'batches' => $batches,
        ]);
    }

    /**
     * Base Query (Common filter)
     */
    private function filteredQuery(Request $request)
    {
        $user = Auth::user();

        $query = QuizAttempt::query()
            ->whereIn('status', [
                'completed_auto',
                'pending_manual_review',
                'result_published',
            ]);

        // ✅ Batch filter
        if ($request->filled('batch_id')) {
            $query->whereHas('quiz', function ($q) use ($request) {
                $q->where('batch_id', $request->batch_id);
            });
        }

        // ✅ Quiz filter
        if ($request->filled('quiz_id')) {
            $query->where('quiz_id', $request->quiz_id);
        }

        // ✅ Date filters
        if ($request->filled('from_date')) {
            $query->whereDate('started_at', '>=', $request->from_date);
        }

        if ($request->filled('to_date')) {
            $query->whereDate('started_at', '<=', $request->to_date);
        }

        // ✅ Status filter
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // 🔥 IMPORTANT: Learner restriction
        if ($user->role === 'learner') {
            $query->where('user_id', $user->id);
        }

        return $query;
    }

    /**
     * Combine retakes -> keep best attempt
     */
    private function getFinalAttempts(Request $request)
    {
        return $this->filteredQuery($request)
            ->with([
                'quiz.batch.trainers',
                'quiz.questions',
                'quiz',
                'user'
            ])
            ->get()
            ->groupBy(function ($attempt) {
                return $attempt->quiz_id . '_' . $attempt->user_id;
            })
            ->map(function ($group) {

                // Choose BEST score attempt
                return $group->sortByDesc('score')->first();
            })
            ->values();
    }

    /**
     * AJAX Filter
     */
    public function filter(Request $request)
    {
        $request->validate([
            'batch_id' => 'required',
            'quiz_id' => 'required'
        ]);

        $attempts = $this->getFinalAttempts($request);

        // dd($attempts);

        $summary = [
            'total' => $attempts->count(),
            'completed' => $attempts->whereIn('status', [
                'completed_auto',
                'result_published'
            ])->count(),
            'pending_manual' => $attempts
                ->where('status', 'pending_manual_review')
                ->count(),
            'average_score' => round($attempts->avg('score') ?? 0, 2),
        ];

        $data = $attempts->map(function ($attempt) {

            $trainer = optional(
                optional($attempt->quiz?->batch)
                    ->trainers
                    ->first()
            )->name ?? '-';

            return [
                'trainer' => $trainer,
                'quiz' => $attempt->quiz->title ?? '-',
                'learner' => $attempt->user->name ?? '-',
                'status' => $attempt->status,
                'score' => $attempt->score ?? '-',
                'total' => $attempt->quiz?->totalMarks() ?? '-',
                'percentage' => $attempt->percentage() ?? 0,
                'result' => $attempt->isPassed() ? 'Pass' : 'Fail',
                'completed_at' => optional($attempt->completed_at)
                    ->format('d M Y, h:i A'),
            ];
        });


        return response()->json([
            'data' => $data,
            'summary' => $summary,
        ]);
    }

    /**
     * Excel Export + Email
     */
    public function exportExcel(Request $request, \App\Services\EmailService $emailService)
    {

        $user = Auth::user();

        $attempts = $this->getFinalAttempts($request);
        if ($attempts->isEmpty()) {
            return back()->with('error', 'No data available for export.');
        }

        $batchName = $attempts->first()?->quiz?->batch?->name ?? 'Batch';
        $quizName  = $attempts->first()?->quiz?->title ?? 'Quiz';

        // ✅ Excel RAW
        $excelContent = Excel::raw(
            new QuizReportExport($attempts),
            \Maatwebsite\Excel\Excel::XLSX
        );

        // ✅ Email HTML
        $html = view('emails.quiz-report', ['user' => $user])->render();

        // ✅ Send Email
        if (!empty($user->email)) {
            try {
                $emailService->send(
                    $user->email,
                    'Quiz Report (Excel)',
                    $html,
                    [[
                        'name' => 'quiz-report.xlsx',
                        'content' => $excelContent,
                        'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                    ]]
                );
            } catch (\Exception $e) {
                Log::error('Quiz Excel Email Failed: ' . $e->getMessage());
            }
        }

        // ✅ Download
        return Excel::download(
            new QuizReportExport($attempts),
            'quiz-report-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    /**
     * PDF Export + Email
     */
    public function exportPdf(Request $request, \App\Services\EmailService $emailService)
    {

        $user = Auth::user();

        $attempts = $this->getFinalAttempts($request);
        if ($attempts->isEmpty()) {
            return back()->with('error', 'No data available.');
        }

        $batchName = $attempts->first()?->quiz?->batch?->name ?? 'Batch';
        $quizName  = $attempts->first()?->quiz?->title ?? 'Quiz';

        // ✅ Convert to clean array (VERY IMPORTANT)
        $data = $attempts->map(function ($a) {

            $quiz = $a->quiz;
            $user = $a->user;

            $trainer = optional($quiz?->batch?->trainers->first())->name ?? '-';

            $score = $a->score ?? 0;
            $total = $quiz?->questions->sum('max_marks') ?? 0;

            $percentage = $total > 0 ? round(($score / $total) * 100, 2) : null;
            $passPercent = $quiz?->minimum_passing_percentage ?? 40;

            return [
                'trainer' => $trainer,
                'learner' => $user->name ?? '-',
                'status' => $a->status,
                'score' => $score,
                'total' => $total ?: '-',
                'percentage' => $percentage !== null ? $percentage . '%' : '-',
                'result' => $percentage !== null && $percentage >= $passPercent ? 'Pass' : 'Fail',
                'started_at' => $a->started_at,
                'completed_at' => $a->completed_at,
            ];
        });

        // ✅ Generate PDF
        $pdf = Pdf::loadView('reports.quiz.pdf', [
            'attempts' => $data,
            'batchName' => $batchName,
            'quizName' => $quizName
        ])->setPaper('a4', 'landscape');

        $pdfContent = $pdf->output();

        // ✅ Email HTML
        $html = view('emails.quiz-report', ['user' => $user])->render();

        // ✅ Send Email
        if (!empty($user->email)) {
            try {
                $emailService->send(
                    $user->email,
                    'Quiz Report (PDF)',
                    $html,
                    [[
                        'name' => 'quiz-report.pdf',
                        'content' => $pdfContent,
                        'mime' => 'application/pdf'
                    ]]
                );
            } catch (\Exception $e) {
                Log::error('Quiz PDF Email Failed: ' . $e->getMessage());
            }
        }

        // ✅ Download
        return $pdf->download('quiz-report-' . now()->format('Ymd-His') . '.pdf');
    }

    /**
     * Load quizzes by batch (AJAX)
     */
    public function getQuizzesByBatch($batchId)
    {
        return Quiz::where('batch_id', $batchId)
            ->orderBy('title')
            ->get(['id', 'title']);
    }
}
