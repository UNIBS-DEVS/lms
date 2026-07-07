<?php

namespace App\Http\Controllers\Reports;

use App\Exports\PerformanceReportExport;
use App\Http\Controllers\Controller;
use App\Mail\AttendanceReportMail;
use App\Mail\PerformanceReportMail;
use App\Models\Batch;
use App\Models\BatchFbSummary;
use App\Models\BatchSession;
use App\Models\QuizAttempt;
use App\Models\QuizResult;
use App\Models\User;
use App\Services\EmailService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

class PerformanceReportController extends Controller
{

    public function index()
    {
        $user = Auth::user();

        $batches = $this->getUserBatches($user);

        return view('reports.performance.index', compact('batches'));
    }

    public function filter(Request $request)
    {
        if (!$request->batch_id) {
            return response()->json([
                'data' => [],
                'summary' => []
            ]);
        }

        $batch_id = $request->batch_id;

        if (!$batch_id) {
            return response()->json([
                'data' => [],
                'summary' => [
                    'attendance' => 0,
                    'quiz' => 0,
                    'feedback' => 0,
                    'avg_score' => 0
                ]
            ]);
        }

        $user = Auth::user();

        $batch = Batch::with('learners')
            ->where('id', $batch_id)

            ->when($user->role === 'trainer', function ($q) use ($user) {
                $q->whereHas(
                    'trainers',
                    fn($t) =>
                    $t->where('trainer_id', $user->id)
                );
            })

            ->when($user->role === 'learner', function ($q) use ($user) {
                $q->whereHas(
                    'learners',
                    fn($l) =>
                    $l->where('learner_id', $user->id)
                );
            })

            ->firstOrFail();

        $sessions = BatchSession::where('batch_id', $batch_id)
            ->when($request->start_date, fn($q) =>
            $q->whereDate('start_date', '>=', $request->start_date))
            ->when($request->end_date, fn($q) =>
            $q->whereDate('end_date', '<=', $request->end_date))
            ->get();

        $data = [];

        $learners = $batch->learners;

        if ($user->role === 'learner') {
            $learners = $learners->where('id', $user->id);
        }

        foreach ($learners as $learner) {

            /* ==================================================
               STEP 1 : ATTENDANCE SCORE
            ================================================== */

            $attendanceScore = $this->calculateAttendance($learner->id, $sessions, $batch);

            /* ==================================================
                STEP 2 : QUIZ SCORE
            ================================================== */

            $quizScore = $this->calculateQuiz($learner->id, $batch_id);

            /* ==================================================
                STEP 3 : FEEDBACK SCORE
            ================================================== */

            $feedbackScore = $this->calculateFeedback($learner->id, $batch_id);

            /* ==================================================
                STEP 4 : FINAL PERFORMANCE
            ================================================== */

            /* convert attendance & feedback to percentage */
            $attendancePercent = ($attendanceScore / 5) * 100;
            $feedbackPercent   = ($feedbackScore / 5) * 100;

            $finalScore =
                ($attendancePercent * $batch->attendance_percentage / 100) +
                ($quizScore * $batch->quiz_percentage / 100) +
                ($feedbackPercent * $batch->feedback_percentage / 100);

            $finalScore = round($finalScore, 2);

            /* ==================================================
               STATUS
            ================================================== */

            if ($finalScore >= $batch->green_percentage) {
                $status = "Green";
            } elseif ($finalScore >= $batch->amber_percentage) {
                $status = "Amber";
            } else {
                $status = "Red";
            }

            $attendancePercent = round(($attendanceScore / 5) * 100, 2);
            $feedbackPercent   = round(($feedbackScore / 5) * 100, 2);

            $data[] = [
                'learner' => $learner->name,
                'attendance' => $attendancePercent,
                'quiz' => round($quizScore, 2),
                'feedback' => $feedbackPercent,
                'avg_score' => round($finalScore, 2),
                'status' => $status
            ];
        }

        /* ==================================================
           SUMMARY
        ================================================== */

        $count = count($data);

        $summary = [
            'attendance' => $count ? round(array_sum(array_column($data, 'attendance')) / $count, 2) : 0,
            'quiz' => $count ? round(array_sum(array_column($data, 'quiz')) / $count, 2) : 0,
            'feedback' => $count ? round(array_sum(array_column($data, 'feedback')) / $count, 2) : 0,
            'avg_score' => $count ? round(array_sum(array_column($data, 'avg_score')) / $count, 2) : 0,
        ];

        return response()->json([
            'data' => $data,
            'summary' => $summary
        ]);
    }

    /* ==================================================
       ATTENDANCE FUNCTION
    ================================================== */
    private function calculateAttendance($learner_id, $sessions, $batch)
    {
        $totalScore = 0;
        $totalSessions = $sessions->count();

        foreach ($sessions as $session) {

            $attendance = $session->attendances()
                ->where('learner_id', $learner_id)
                ->first();

            if (!$attendance) continue;

            $score = 0;

            if ($attendance->isPresent()) {
                $score += $batch->present_value;
            }

            if ($attendance->isLate()) {
                $score -= $batch->late_entry_value;
            }

            if ($attendance->isEarlyExit()) {
                $score -= $batch->early_exit_value;
            }

            $totalScore += $score;
        }

        return $totalSessions
            ? round($totalScore / $totalSessions, 2)
            : 0;
    }

    /* ==================================================
       QUIZ FUNCTION (BEST ATTEMPT)
    ================================================== */
    private function calculateQuiz($learner_id, $batch_id)
    {
        $results = QuizResult::where('learner_id', $learner_id)
            ->whereHas('attempt', function ($q) use ($batch_id) {
                $q->where('batch_id', $batch_id);
            })
            ->get();

        if ($results->isEmpty()) {
            return 0;
        }

        $bestScores = $results
            ->groupBy('quiz_attempt_id')
            ->map(fn($group) => $group->max('percentage'));

        return round($bestScores->avg(), 2);
    }

    /* ==================================================
       FEEDBACK FUNCTION
    ================================================== */
    private function calculateFeedback($learner_id, $batch_id)
    {
        $feedbacks = BatchFbSummary::where('batch_id', $batch_id)
            ->where('submitted_by', $learner_id)
            ->pluck('avg_score');

        if ($feedbacks->isEmpty()) {
            return 0;
        }

        return round($feedbacks->avg(), 2);
    }

    // public function exportExcel(Request $request)
    // {
    //     $request->validate([
    //         'batch_id' => 'required|exists:batches,id'
    //     ]);

    //     $user = Auth::user();

    //     [$batch, $sessions, $learners] = $this->getFilteredData($request, $user);

    //     $data = $this->buildPerformanceData($batch, $learners, $sessions);

    //     $batchName = $batch->name;
    //     $startDate = $request->start_date ?? '-';
    //     $endDate   = $request->end_date ?? '-';
    //     $clientCode = session('client_code');

    //     if (!empty($user->email)) {
    //         Mail::to($user->email)->later(
    //             now()->addSeconds(5),
    //             new PerformanceReportMail(
    //                 $data->toArray(),
    //                 $user,
    //                 'excel',
    //                 $batchName,
    //                 $startDate,
    //                 $endDate,
    //                 $clientCode
    //             )
    //         );
    //     }

    //     return Excel::download(
    //         new PerformanceReportExport($data, $batchName, $startDate, $endDate),
    //         'Performance Report-' . now()->format('Ymd-His') . '.xlsx'
    //     );
    // }

    // public function exportPdf(Request $request)
    // {
    //     $request->validate([
    //         'batch_id' => 'required|exists:batches,id'
    //     ]);

    //     $user = Auth::user();

    //     [$batch, $sessions, $learners] = $this->getFilteredData($request, $user);

    //     $data = $this->buildPerformanceData($batch, $learners, $sessions);

    //     $batchName = $batch->name;
    //     $startDate = $request->start_date ?? '-';
    //     $endDate   = $request->end_date ?? '-';
    //     $clientCode = session('client_code');

    //     if (!empty($user->email)) {
    //         Mail::to($user->email)->later(
    //             now()->addSeconds(5),
    //             new PerformanceReportMail(
    //                 $data->toArray(),
    //                 $user,
    //                 'pdf',
    //                 $batchName,
    //                 $startDate,
    //                 $endDate,
    //                 $clientCode
    //             )
    //         );
    //     }

    //     return Pdf::loadView('reports.performance.pdf', [
    //         'performances' => $data,
    //         'batchName' => $batchName,
    //         'startDate' => $startDate,
    //         'endDate' => $endDate
    //     ])
    //         ->setPaper('a4', 'landscape')
    //         ->download('Performance Report-' . now()->format('Ymd-His') . '.pdf');
    // }


    public function exportExcel(Request $request, \App\Services\EmailService $emailService)
    {
        $request->validate([
            'batch_id' => 'required|exists:batches,id'
        ]);

        $user = Auth::user();

        [$batch, $sessions, $learners] = $this->getFilteredData($request, $user);

        $data = $this->buildPerformanceData($batch, $learners, $sessions);

        $batchName = $batch->name;
        $startDate = $request->start_date ?? '-';
        $endDate   = $request->end_date ?? '-';

        // ✅ FILE NAME
        $fileName = 'performance-report-' . time() . '.xlsx';
        $filePath = storage_path('app/temp/' . $fileName);

        // ✅ ENSURE DIRECTORY EXISTS
        if (!file_exists(storage_path('app/temp'))) {
            mkdir(storage_path('app/temp'), 0777, true);
        }

        // ✅ GENERATE EXCEL CONTENT (IMPORTANT FIX)
        $excelContent = \Maatwebsite\Excel\Facades\Excel::raw(
            new \App\Exports\PerformanceReportExport($data, $batchName, $startDate, $endDate),
            \Maatwebsite\Excel\Excel::XLSX
        );

        // ✅ SAVE FILE MANUALLY
        file_put_contents($filePath, $excelContent);

        // 🔍 DEBUG (optional)
        // dd(file_exists($filePath));

        // ✅ EMAIL
        $html = view('emails.performance_report', ['user' => $user])->render();

        try {
            if (!empty($user->email)) {
                $emailService->send(
                    $user->email,
                    'Performance Report (Excel)',
                    $html,
                    [[
                        'path' => $filePath,
                        'name' => $fileName,
                        'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                    ]]
                );
            }
        } catch (\Exception $e) {
            Log::error('Performance Excel Email Failed: ' . $e->getMessage());
        }

        // ✅ DOWNLOAD + DELETE
        return response()->download($filePath)->deleteFileAfterSend(true);
    }


    public function exportPdf(Request $request, \App\Services\EmailService $emailService)
    {
        $request->validate([
            'batch_id' => 'required|exists:batches,id'
        ]);

        $user = Auth::user();

        [$batch, $sessions, $learners] = $this->getFilteredData($request, $user);

        $data = $this->buildPerformanceData($batch, $learners, $sessions);

        $batchName = $batch->name;
        $startDate = $request->start_date ?? '-';
        $endDate   = $request->end_date ?? '-';

        // ✅ GENERATE PDF
        $pdf = Pdf::loadView('reports.performance.pdf', [
            'performances' => $data,
            'batchName' => $batchName,
            'startDate' => $startDate,
            'endDate' => $endDate
        ])->setPaper('a4', 'landscape');

        // ✅ FILE NAME
        $fileName = 'performance-report-' . time() . '.pdf';
        $filePath = storage_path('app/temp/' . $fileName);

        // ✅ CREATE DIRECTORY
        if (!file_exists(storage_path('app/temp'))) {
            mkdir(storage_path('app/temp'), 0777, true);
        }

        file_put_contents($filePath, $pdf->output());

        // ✅ EMAIL
        $html = view('emails.performance_report', ['user' => $user])->render();

        try {
            if (!empty($user->email)) {
                $emailService->send(
                    $user->email,
                    'Performance Report (PDF)',
                    $html,
                    [[
                        'path' => $filePath,
                        'name' => $fileName,
                        'mime' => 'application/pdf'
                    ]]
                );
            }
        } catch (\Exception $e) {
            Log::error('Performance PDF Email Failed: ' . $e->getMessage());
        }

        return response()->download($filePath)->deleteFileAfterSend(true);
    }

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

        if ($user->role === 'learner') {
            return Batch::whereHas('learners', function ($q) use ($user) {
                $q->where('learner_id', $user->id);
            })->orderBy('name')->get();
        }

        return collect();
    }

    private function getFilteredData($request, $user)
    {
        $batch = Batch::with('learners')
            ->where('id', $request->batch_id)

            ->when($user->role === 'trainer', function ($q) use ($user) {
                $q->whereHas('trainers', fn($t) => $t->where('trainer_id', $user->id));
            })

            ->when($user->role === 'learner', function ($q) use ($user) {
                $q->whereHas('learners', fn($l) => $l->where('learner_id', $user->id));
            })

            ->firstOrFail();

        $sessions = BatchSession::where('batch_id', $batch->id)
            ->when($request->start_date, fn($q) =>
            $q->whereDate('start_date', '>=', $request->start_date))
            ->when($request->end_date, fn($q) =>
            $q->whereDate('start_date', '<=', $request->end_date))
            ->get();

        $learners = $batch->learners;

        if ($user->role === 'learner') {
            $learners = $learners->where('id', $user->id);
        }

        return [$batch, $sessions, $learners];
    }

    private function buildPerformanceData($batch, $learners, $sessions)
    {
        return collect($learners)->map(function ($learner) use ($batch, $sessions) {

            $attendanceScore = $this->calculateAttendance($learner->id, $sessions, $batch);
            $quizScore = $this->calculateQuiz($learner->id, $batch->id);
            $feedbackScore = $this->calculateFeedback($learner->id, $batch->id);

            $attendancePercent = ($attendanceScore / 5) * 100;
            $feedbackPercent   = ($feedbackScore / 5) * 100;

            $finalScore =
                ($attendancePercent * $batch->attendance_percentage / 100) +
                ($quizScore * $batch->quiz_percentage / 100) +
                ($feedbackPercent * $batch->feedback_percentage / 100);

            $finalScore = round($finalScore, 2);

            $status = $finalScore >= $batch->green_percentage
                ? 'Green'
                : ($finalScore >= $batch->amber_percentage ? 'Amber' : 'Red');

            return [
                'learner' => $learner->name,
                'attendance' => round($attendancePercent, 2),
                'quiz' => round($quizScore, 2),
                'feedback' => round($feedbackPercent, 2),
                'avg_score' => $finalScore,
                'status' => $status
            ];
        });
    }
}
