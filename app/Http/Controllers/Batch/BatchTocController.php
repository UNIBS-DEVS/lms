<?php

namespace App\Http\Controllers\Batch;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\BatchToc;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BatchTocController extends Controller
{
    public function index(Batch $batch)
    {
        $user = auth()->user();

        if ($user->role === 'learner') {
            $isAssigned = \App\Models\Batch::where('id', $batch->id)
                ->whereHas('learners', function ($q) use ($user) {
                    $q->where('users.id', $user->id);
                })->exists();

            if (!$isAssigned) {
                abort(403, 'Unauthorized batch access');
            }
        }

        $tocs = $batch->tocs()
            ->with(['course', 'trainer']) // ✅ eager load
            ->orderBy('planned_start_date')
            ->get();

        return view('batch_toc.index', compact('batch', 'tocs'));
    }

    public function create(Batch $batch)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can create batch TOCs');
        }

        $courses = $batch->courses; // ✅ only assigned courses

        $trainers = $batch->trainers; // batch assigned trainers

        return view('batch_toc.create', compact('batch', 'courses', 'trainers'));
    }

    public function store(Request $request, Batch $batch)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can create batch TOCs');
        }

        abort_unless(
            $batch->trainers()->where('trainer_id', $request->trainer_id)->exists(),
            403,
            'Trainer not assigned to this batch.'
        );

        $validated = $request->validate([
            'course_id'        => 'required|exists:courses,id',
            'trainer_id'       => 'required|exists:users,id',
            'title'            => 'required|string|max:255',
            'planned_start_date'  => 'required|date',
            'planned_end_date'    => 'required|date|after_or_equal:planned_start_date',
            'remark_admin'     => 'nullable|string',
        ]);

        $batch->tocs()->create([
            ...$validated,
            'created_by' => Auth::id(),
        ]);

        return redirect()
            ->route('batches.toc.index', $batch)
            ->with('success', 'Batch TOC added successfully.');
    }

    public function edit(Batch $batch, BatchToc $toc)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can edit batch TOCs');
        }

        $courses = $batch->courses; // ✅ only assigned courses

        $trainers = $batch->trainers;

        return view('batch_toc.edit', compact('batch', 'toc', 'courses', 'trainers'));
    }

    public function update(Request $request, Batch $batch, BatchToc $toc)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can update batch TOCs');
        }

        abort_unless(
            $batch->trainers()->where('trainer_id', $request->trainer_id)->exists(),
            403,
            'Trainer not assigned to this batch.'
        );

        $validated = $request->validate([
            'course_id'        => 'required|exists:courses,id',
            'trainer_id'       => 'required|exists:users,id',
            'title'            => 'required|string|max:255',
            'planned_start_date'  => 'required|date',
            'planned_end_date'    => 'required|date|after_or_equal:planned_start_date',
            'remark_admin'     => 'nullable|string',
        ]);

        $toc->update([
            ...$validated,
            'updated_by' => Auth::id(),
        ]);

        return redirect()
            ->route('batches.toc.index', $batch)
            ->with('success', 'Batch TOC updated successfully.');
    }

    public function destroy(Batch $batch, BatchToc $toc)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can delete batch TOCs');
        }

        $toc->delete();

        return redirect()
            ->route('batches.toc.index', $batch)
            ->with('success', 'Batch TOC deleted successfully.');
    }

    public function progressIndex($batchId = null)
    {
        $user = auth()->user();

        $query = \App\Models\Batch::with('tocs');

        // 👇 If batchId is provided → filter only that batch
        if ($batchId) {
            $query->where('id', $batchId);
        }

        // 👇 Learner restriction
        if ($user->role === 'learner') {
            $query->whereHas('learners', function ($q) use ($user) {
                $q->where('users.id', $user->id);
            });
        }

        // $batches = $query->get();

        $user = auth()->user();

        if ($user->role === 'trainer') {
            $batches = \App\Models\Batch::whereHas('trainers', function ($query) use ($user) {
                $query->where('users.id', $user->id);
            })
                ->with('tocs')
                ->get();
        } elseif ($user->role === 'learner') {
            $batches = $user->batches()
                ->with('tocs')
                ->get();
        } else {
            // admin
            $batches = \App\Models\Batch::with('tocs')->get();
        }


        return view('batch_toc.progress-index', compact('batches'));
    }

    // Trainer edit page
    public function progressEdit(Batch $batch, BatchToc $toc)
    { 
        if (Auth::user()->role === 'trainer') {
            abort_unless(
                $batch->trainers()->where('trainer_id', Auth::id())->exists(),
                403
            );
        }

        return view('batch_toc.progress-edit', compact('batch', 'toc'));
    }

    // Trainer update
    public function progressUpdate(Request $request, Batch $batch, BatchToc $toc)
    {
        // Only trainer can update
        if (Auth::user()->role === 'trainer') {

            $isTrainerAssigned = $batch->trainers()
                ->where('users.id', Auth::id())
                ->exists();

            abort_unless($isTrainerAssigned, 403, 'Unauthorized access.');
        }

        // Ensure TOC belongs to this batch
        if ($toc->batch_id != $batch->id) {
            abort(404);
        }

        $validated = $request->validate([
            'actual_start_date' => 'nullable|date',
            'actual_end_date'   => 'nullable|date|after_or_equal:actual_start_date',
            'remark_trainer'    => 'nullable|string|max:1000',
            'status'            => 'required|in:planned,in_progress,on_hold,completed',
            'percentage'        => 'nullable|integer|min:0|max:100',
        ]);

        // Auto percentage based on status
        if ($validated['status'] === 'completed') {
            $validated['percentage'] = 100;
        }

        if ($validated['status'] === 'planned') {
            $validated['percentage'] = 0;
        }

        // Auto set dates
        if (
            empty($toc->actual_start_date) &&
            in_array($validated['status'], ['in_progress', 'completed'])
        ) {
            $validated['actual_start_date'] = now()->toDateString();
        }

        if (
            $validated['status'] === 'completed' &&
            empty($validated['actual_end_date'])
        ) {
            $validated['actual_end_date'] = now()->toDateString();
        }

        $toc->update($validated);

        return redirect()
            ->route('progress.index')
            ->with('success', 'Progress updated successfully.');
    }
}
