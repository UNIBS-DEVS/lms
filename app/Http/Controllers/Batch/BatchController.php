<?php

namespace App\Http\Controllers\Batch;

use App\Http\Controllers\Controller;
use App\Mail\BatchCreatedMail;
use App\Models\Batch;
use App\Models\Course;
use App\Models\User;
use App\Services\EmailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class BatchController extends Controller
{
    public function index()
    {
        $batches = Batch::with(['courses', 'trainers', 'customer'])
            ->latest()
            ->get();

        return view('batches.index', compact('batches'));
    }

    public function create()
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can create batches');
        }

        $customers = User::where('role', 'customer')->where('status', 'active')->get();

        return view('batches.create', compact('customers'));
    }

    public function store(Request $request, EmailService $emailService)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can store batches');
        }

        $limitByPresentValue = function ($attribute, $value, $fail) use ($request) {
            if ($request->filled('present_value') && $value > $request->present_value) {
                $label = ucfirst(str_replace('_', ' ', $attribute));
                $fail("{$label} cannot be greater than Present Value.");
            }
        };

        $validated = $request->validate([
            'name'        => 'required|unique:batches,name|max:255',
            'status'      => 'required|in:active,inactive',
            'customer_id' => 'required|exists:users,id',

            'start_date'  => 'required|date',
            'end_date'    => 'nullable|date|after_or_equal:start_date',

            // ADD THESE
            'attendance_percentage' => 'required|integer|min:0|max:100',
            'quiz_percentage'       => 'required|integer|min:0|max:100',
            'feedback_percentage'   => 'required|integer|min:0|max:100',

            'red_percentage'   => 'required|integer|min:0|max:100',
            'amber_percentage' => 'required|integer|min:0|max:100',
            'green_percentage' => 'required|integer|min:0|max:100',

            // Values
            'present_value' => 'required|integer|min:0',

            'late_entry_value' => ['required', 'numeric', 'min:0', $limitByPresentValue],
            'early_exit_value' => ['required', 'numeric', 'min:0', $limitByPresentValue],
        ]);

        // ✅ Enforce total = 100
        $total =
            ($validated['attendance_percentage'] ?? 0) +
            ($validated['quiz_percentage'] ?? 0) +
            ($validated['feedback_percentage'] ?? 0);

        if ($total !== 100) {
            return back()
                ->withErrors([
                    'reports_setting' =>
                    'Attendance %, Quiz %, and Feedback % must total exactly 100.',
                ])
                ->withInput();
        }
        // ✅ Set created_by manually
        $validated['created_by'] = Auth::id();

        $batch = Batch::create($validated);
        $batch->load('customer');

        $createdByName = Auth::user()->name;

        // ✅ Same as UserController
        $clientCode = session('client_code');

        if (!$clientCode) {
            return redirect()
                ->route('batches.index')
                ->with('error', 'Client session expired. Please login again.');
        }

        if ($batch->customer && $batch->customer->email) {

            $mailData = [
                'batch' => $batch,
                'createdBy' => $createdByName,
            ];

            $html = view('emails.batch_created', $mailData)->render();

            $emailService->send(
                $batch->customer->email,
                'Batch Created',
                $html
            );
        }

        return redirect()
            ->route('batches.index')
            ->with('success', 'Batch created successfully and email sent to customer.');
    }

    public function show(Batch $batch)
    {
        // Load relations explicitly (safe + clear)
        $batch->load(['customer']);

        return view('batches.show', compact('batch'));
    }

    public function edit(Batch $batch)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can edit batches');
        }

        $customers = User::where('role', 'customer')->where('status', 'active')->get();

        return view('batches.edit', compact('batch', 'customers'));
    }

    public function update(Request $request, Batch $batch)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can update batches');
        }

        $limitByPresentValue = function ($attribute, $value, $fail) use ($request) {
            if ($request->filled('present_value') && $value > $request->present_value) {
                $label = ucfirst(str_replace('_', ' ', $attribute));
                $fail("{$label} cannot be greater than Present Value.");
            }
        };

        $validated = $request->validate([
            'name' => [
                'required',
                'max:255',
                Rule::unique('batches', 'name')->ignore($batch->id),
            ],

            'status'      => 'required|in:active,inactive',
            'customer_id' => 'required|exists:users,id',

            'start_date'  => 'required|date',
            'end_date'    => 'nullable|date|after_or_equal:start_date',

            // 🔹 ADD THESE 
            'attendance_percentage' => 'required|integer|min:0|max:100',
            'quiz_percentage'       => 'required|integer|min:0|max:100',
            'feedback_percentage'   => 'required|integer|min:0|max:100',

            'red_percentage'   => 'required|integer|min:0|max:100',
            'amber_percentage' => 'required|integer|min:0|max:100',
            'green_percentage' => 'required|integer|min:0|max:100',

            // Values
            'present_value' => 'required|integer|min:0',

            'late_entry_value' => ['required', 'numeric', 'min:0', $limitByPresentValue],
            'early_exit_value' => ['required', 'numeric', 'min:0', $limitByPresentValue],
        ]);

        // ✅ Enforce total = 100
        $total =
            ($validated['attendance_percentage'] ?? 0) +
            ($validated['quiz_percentage'] ?? 0) +
            ($validated['feedback_percentage'] ?? 0);

        if ($total !== 100) {
            return back()
                ->withErrors([
                    'reports_setting' =>
                    'Attendance %, Quiz %, and Feedback % must total exactly 100.',
                ])
                ->withInput();
        }

        $batch->update($validated);

        return redirect()
            ->route('batches.index')
            ->with('success', 'Batch updated successfully.');
    }

    public function destroy(Batch $batch)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can delete batches');
        }

        $batch->delete();

        return redirect()
            ->route('batches.index')
            ->with('success', 'Batch deleted successfully.');
    }
}
