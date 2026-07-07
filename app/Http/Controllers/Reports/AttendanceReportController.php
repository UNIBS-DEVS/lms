<?php

namespace App\Http\Controllers\Reports;

use App\Exports\AttendanceReportExport;
use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\SessionAttendance;
use App\Services\EmailService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Log;
use Maatwebsite\Excel\Excel as ExcelExcel;
use Maatwebsite\Excel\Facades\Excel;

class AttendanceReportController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        if ($user->role === 'admin') {
            $batches = Batch::orderBy('name')->get();
        } elseif ($user->role === 'trainer') {
            $batches = Batch::whereHas('trainers', function ($q) use ($user) {
                $q->where('users.id', $user->id);
            })->orderBy('name')->get();
        } elseif ($user->role === 'learner') {
            $batches = Batch::whereHas('learners', function ($q) use ($user) {
                $q->where('users.id', $user->id);
            })->orderBy('name')->get();
        } else {
            $batches = Batch::where('customer_id', $user->id)
                ->orderBy('name')->get();
        }

        return view('reports.attendance.index', [
            'batches' => $batches,
            'attendances' => collect(),
            'summary' => [
                'present' => 0,
                'absent' => 0,
                'late_entry' => 0,
                'early_exit' => 0,
            ],
        ]);
    }

    private function filteredQuery(Request $request)
    {
        $user = Auth::user();

        $query = SessionAttendance::with([
            'learner:id,name',
            'session:id,batch_id,session_name,start_date,start_time',
            'session.batch:id,name',
            'session.course:id,name',
            'session.trainer:id,name',
        ]);

        if ($request->filled('batch_id')) {
            $query->whereHas('session', fn($q) => $q->where('batch_id', $request->batch_id));
        }

        if ($request->filled('from_date')) {
            $query->whereHas('session', fn($q) => $q->whereDate('start_date', '>=', $request->from_date));
        }

        if ($request->filled('to_date')) {
            $query->whereHas('session', fn($q) => $q->whereDate('start_date', '<=', $request->to_date));
        }

        if ($user->role === 'trainer') {
            $query->whereHas('session.batch.trainers', function ($q) use ($user) {
                $q->where('users.id', $user->id);
            });
        }

        if ($request->status === 'present') {
            $query->where('is_present', 1);
        } elseif ($request->status === 'absent') {
            $query->where('is_present', 0);
        }

        if ($user->role === 'learner') {
            $query->where('learner_id', $user->id);
        }

        return $query;
    }

    /**
     * ✅ KEEP THIS (VERY IMPORTANT)
     */
    public function filter(Request $request)
    {
        $request->validate([
            'batch_id' => 'required',
        ]);

        $query = $this->filteredQuery($request)
            ->with(['session.batch', 'session.course', 'session.trainer', 'learner']);

        $attendances = $query->latest('marked_at')->get();

        $summary = [
            'total' => $attendances->count(),
            'present' => $attendances->where('is_present', 1)->count(),
            'absent' => $attendances->where('is_present', 0)->count(),
            'late_entry' => $attendances->where('late_entry', 1)->count(),
            'early_exit' => $attendances->where('early_exit', 1)->count(),
        ];

        $data = $attendances->map(function ($item) {
            return [
                'session_name' => $item->session->session_name ?? '-',
                'batch_name' => $item->session->batch->name ?? '-',
                'session_date' => $item->session->start_date
                    ? \Carbon\Carbon::parse($item->session->start_date)->format('d M Y') . ' ' .
                    \Carbon\Carbon::parse($item->session->start_time)->format('H:i:s')
                    : '-',
                'learner_name' => $item->learner->name ?? '-',
                'present' => $item->is_present ? 'present' : 'absent',
                'late_entry' => $item->late_entry ? 'yes' : 'no',
                'early_exit' => $item->early_exit ? 'yes' : 'no',
                'marked_at' => $item->marked_at
                    ? \Carbon\Carbon::parse($item->marked_at)->format('d M Y, H:i:s')
                    : '-',
            ];
        });

        return response()->json([
            'data' => $data,
            'summary' => $summary,
        ]);
    }

    /**
     * ✅ UPDATED ONLY THIS
     */
    public function exportExcel(Request $request, EmailService $emailService)
    {
        $user = Auth::user();

        // $attendances = $this->filteredQuery($request)->get();

        $attendances = $this->filteredQuery($request)
            ->with(['session.batch', 'session.course', 'session.trainer', 'learner'])
            ->get();


        $excelContent = Excel::raw(
            new AttendanceReportExport($attendances),
            ExcelExcel::XLSX
        );

        $html = view('emails.attendance-report', ['user' => $user])->render();

        if (!empty($user->email)) {
            $emailService->send(
                $user->email,
                'Attendance Report (Excel)',
                $html,
                [[
                    'name' => 'attendance-report.xlsx',
                    'content' => $excelContent,
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                ]]
            );
        }

        return Excel::download(
            new AttendanceReportExport($attendances),
            'attendance-report.xlsx'
        );
    }

    /**
     * ✅ UPDATED ONLY THIS
     */
    // public function exportPdf(Request $request, EmailService $emailService)
    // {
    //     $user = Auth::user();

    //     // $attendances = $this->filteredQuery($request)->get();

    //     $attendances = $this->filteredQuery($request)
    //         ->with(['session.batch', 'session.course', 'session.trainer', 'learner'])
    //         ->get();


    //     if (!$request->filled('batch_id')) {
    //         return back()->with('error', 'Batch is required');
    //     }

    //     // dd($request->all(), $attendances->count());

    //     $pdf = Pdf::loadView('reports.attendance.pdf', [
    //         'attendances' => $attendances,
    //         'batchName' => null,
    //         'courseName' => null
    //     ])->setPaper('a4', 'landscape');

    //     $pdfContent = $pdf->output();

    //     $html = view('emails.attendance-report', ['user' => $user])->render();

    //     if (!empty($user->email)) {
    //         $emailService->send(
    //             $user->email,
    //             'Attendance Report (PDF)',
    //             $html,
    //             [[
    //                 'name' => 'attendance-report.pdf',
    //                 'content' => $pdfContent,
    //                 'mime' => 'application/pdf'
    //             ]]
    //         );
    //     }

    //     return $pdf->download('attendance-report.pdf');
    // }


    public function exportPdf(Request $request, EmailService $emailService)
    {
        $user = Auth::user();

        $attendances = $this->filteredQuery($request)
            ->with(['session.batch', 'session.course', 'session.trainer', 'learner'])
            ->get();

        $data = $attendances->map(function ($a) {
            return [
                'trainer' => $a->session->trainer->name ?? '-',
                'learner' => $a->learner->name ?? '-',
                'session' => $a->session->session_name ?? '-',
                'date' => $a->session && $a->session->start_date
                    ? \Carbon\Carbon::parse($a->session->start_date)->format('d M Y') . ' ' .
                    \Carbon\Carbon::parse($a->session->start_time)->format('H:i:s')
                    : '-',
                'status' => $a->is_present ? 'Present' : 'Absent',
                'late_entry' => $a->late_entry ? 'Yes' : '-',
                'early_exit' => $a->early_exit ? 'Yes' : '-',
            ];
        });

        $batchName = optional($attendances->first()?->session?->batch)->name ?? 'All Batches';
        $courseName = optional($attendances->first()?->session?->course)->name ?? 'All Courses';

        $pdf = Pdf::loadView('reports.attendance.pdf', [
            'attendances' => $data,
            'batchName' =>  $batchName,
            'courseName' => $courseName
        ])->setPaper('a4', 'landscape');

        // ✅ UNIQUE FILE NAME (IMPORTANT)
        $fileName = 'attendance-report-' . time() . '.pdf';
        $filePath = storage_path('app/temp/' . $fileName);

        // ✅ ENSURE DIRECTORY EXISTS
        if (!file_exists(storage_path('app/temp'))) {
            mkdir(storage_path('app/temp'), 0777, true);
        }

        file_put_contents($filePath, $pdf->output());

        // ✅ EMAIL HTML
        $html = view('emails.attendance-report', ['user' => $user])->render();

        try {
            if (!empty($user->email)) {
                $emailService->send(
                    $user->email,
                    'Attendance Report (PDF)',
                    $html,
                    [[
                        'path' => $filePath,
                        'name' => $fileName,
                        'mime' => 'application/pdf'
                    ]]
                );
            }
        } catch (\Exception $e) {
            Log::error('Email sending failed: ' . $e->getMessage());
        }

        // ✅ DOWNLOAD + AUTO DELETE
        return response()->download($filePath)->deleteFileAfterSend(true);
    }
}
