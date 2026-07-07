<?php

namespace App\Http\Controllers\Session;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\SessionAuthorization;
use App\Models\BatchSession;
use App\Models\SessionAttendance;
use App\Services\EmailService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SessionAttendanceController extends Controller
{
    use SessionAuthorization;

    public function index(BatchSession $session)
    {
        $this->authorizeSession($session);

        if (Carbon::parse($session->start_date)->isFuture()) {
            abort(403, 'Attendance can only be marked on or after session date.');
        }

        $learners = $session->batch
            ->learners()
            ->orderBy('name', 'asc')
            ->get();

        $attendance = SessionAttendance::where('session_id', $session->id)
            ->get()
            ->keyBy('learner_id');

        return view('sessions.attendance.index', compact(
            'session',
            'learners',
            'attendance'
        ));
    }

    public function store(Request $request, BatchSession $session)
    {
        $this->authorizeSession($session);

        if (!in_array(Auth::user()->role, ['admin', 'trainer'])) {
            abort(403);
        }

        if (Carbon::parse($session->start_date)->isFuture()) {
            return back()->with('error', 'Attendance cannot be marked before session date.');
        }

        $request->validate([
            'attendance' => 'required|array',
        ]);

        foreach ($request->attendance as $learnerId => $data) {

            $isPresent = isset($data['is_present']);

            SessionAttendance::updateOrCreate(
                [
                    'session_id' => $session->id,
                    'learner_id' => $learnerId,
                ],
                [
                    'is_present' => $isPresent,
                    'late_entry' => isset($data['late_entry']),
                    'early_exit' => isset($data['early_exit']),
                    'remarks'    => $data['remarks'] ?? null,
                    'marked_at'  => now(),
                    'marked_by'  => Auth::id(),
                    'source'     => 'trainer',
                ]
            );
        }

        return back()->with('success', 'Attendance saved successfully.');
    }

    /**
     * SEND EMAIL USING EmailService (NO QUEUE)
     */
    public function sendAttendanceEmail(BatchSession $session, EmailService $emailService)
    {
        $this->authorizeSession($session);

        $session->load(['batch.customer', 'trainer', 'batch.learners']);

        $emails = collect([
            $session->batch->customer?->email,
            $session->trainer?->email,
        ])->filter()->toArray();

        if (empty($emails)) {
            return back()->with('error', 'No email recipients found.');
        }

        $attendance = SessionAttendance::where('session_id', $session->id)
            ->with('learner')
            ->get();

        // ✅ Email HTML
        $html = view('emails.session_attendance', [
            'session'    => $session,
            'attendance' => $attendance
        ])->render();

        // ✅ PDF GENERATE
        // $pdf = Pdf::loadView('emails.session_attendance_pdf', [
        //     'session'    => $session,
        //     'attendance' => $attendance
        // ]);

        $pdf = Pdf::loadView('sessions.attendance.pdf', [
            'session'    => $session,
            'attendance' => $attendance
        ]);

        $pdfContent = $pdf->output();

        // ✅ SEND WITH ATTACHMENT
        $emailService->send(
            $emails,
            'Attendance Report: ' . $session->session_name,
            $html,
            [
                [
                    'name' => 'attendance.pdf',
                    'content' => $pdfContent,
                    'mime' => 'application/pdf'
                ]
            ]
        );

        return back()->with('success', 'Attendance email sent with PDF.');
    }
}
