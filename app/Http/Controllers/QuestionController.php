<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseTopic;
use App\Models\Question;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class QuestionController extends Controller
{
    public function index(Request $request)
    {
        $questions = Question::with(['course', 'topic'])
            ->when($request->course_id, fn($q) => $q->where('course_id', $request->course_id))
            ->when($request->topic_id, fn($q) => $q->where('topic_id', $request->topic_id))
            ->when($request->question_type, fn($q) => $q->where('question_type', $request->question_type))
            ->latest()
            ->paginate(10);

        return view('questions.index', [
            'questions' => $questions,
            'courses' => Course::all(),
            'topics' => CourseTopic::all(),
        ]);
    }

    public function create()
    {
        return view('questions.create', [
            'courses' => Course::orderBy('id')->get(),
            'topics'  => CourseTopic::orderBy('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'course_id' => 'required|exists:courses,id',
            'topic_id' => 'required|exists:course_topics,id',
            'question_type' => 'required|in:single_choice,multiple_choice,text,file',
            'question_text' => 'required|string',
            'max_marks' => 'required|numeric|min:0',
            'negative_marks' => 'nullable|numeric|min:0',
            'marking_type' => 'required|in:automatic,manual',

            'question_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'options.*.image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',

            'allowed_file_types' => 'nullable|string',
            'max_file_size_mb'   => 'nullable|integer|min:1',
            'question_file'      => 'nullable|file',
        ]);

        $questionImage = null;

        if ($request->hasFile('question_image')) {
            $questionImage = $request->file('question_image')
                ->store('question_images', 'public');
        }

        DB::transaction(function () use ($request, $validated, $questionImage) {

            $question = Question::create([
                'course_id' => $validated['course_id'],
                'topic_id' => $validated['topic_id'],
                'question_type' => $validated['question_type'],
                'question_text' => $validated['question_text'],

                'question_image' => $questionImage,

                'max_marks' => $validated['max_marks'],
                'negative_marks' => $validated['negative_marks'] ?? 0,
                'marking_type' => $validated['marking_type'],
                'is_active' => true,
            ]);

            if (in_array($question->question_type, ['single_choice', 'multiple_choice'])) {

                $correctIndex = $request->correct_option;

                foreach ($request->options ?? [] as $index => $option) {

                    $optionImage = null;

                    if (isset($option['image'])) {
                        $optionImage = $option['image']
                            ->store('option_images', 'public');
                    }

                    $question->options()->create([
                        'option_text' => $option['text'],
                        'option_image' => $optionImage,
                        'is_correct' =>
                        $question->question_type === 'single_choice'
                            ? ((string)$index === (string)$correctIndex)
                            : isset($option['is_correct']),
                    ]);
                }
            }

            if ($question->question_type === 'file') {

                $allowedTypes = collect(explode(',', $request->allowed_file_types))
                    ->map(fn($t) => strtolower(trim(str_replace('.', '', $t))))
                    ->filter()
                    ->implode(',');

                $filePath = null;

                if ($request->hasFile('question_file')) {
                    $filePath = $request->file('question_file')
                        ->store('question_files', 'public');
                }

                $question->fileSettings()->create([
                    'allowed_file_types' => $allowedTypes,
                    'max_file_size_mb'   => $request->max_file_size_mb ?? 2,
                    'file_path'          => $filePath,
                ]);
            }
        });

        return redirect()->route('questions.index')
            ->with('success', 'Question created successfully.');
    }

    public function edit(Question $question)
    {
        $question->load([
            'options',
            'fileSettings',
        ]);

        return view('questions.edit', [
            'question' => $question,
            'courses'  => Course::all(),
            'topics'   => CourseTopic::all(),
        ]);
    }

    public function update(Request $request, Question $question)
    {
        $validated = $request->validate([
            'course_id'        => 'required|exists:courses,id',
            'topic_id'         => 'required|exists:course_topics,id',
            'question_type'    => 'required|in:single_choice,multiple_choice,text,file',
            'question_text'    => 'required|string',
            'max_marks'        => 'required|numeric|min:0',
            'negative_marks'   => 'nullable|numeric|min:0',
            'marking_type'     => 'required|in:automatic,manual',

            'question_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'options.*.image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',

            'allowed_file_types' => 'nullable|string',
            'max_file_size_mb'   => 'nullable|integer|min:1',
            'question_file'      => 'nullable|file',
        ]);

        $questionImage = $question->question_image;

        if ($request->hasFile('question_image')) {

            if ($questionImage) {
                Storage::disk('public')->delete($questionImage);
            }

            $questionImage = $request->file('question_image')
                ->store('question_images', 'public');
        }

        DB::transaction(function () use ($request, $validated, $question, $questionImage) {

            $question->update([
                'course_id'      => $validated['course_id'],
                'topic_id'       => $validated['topic_id'],
                'question_type'  => $validated['question_type'],
                'question_text'  => $validated['question_text'],
                'question_image' => $questionImage,
                'max_marks'      => $validated['max_marks'],
                'negative_marks' => $validated['negative_marks'] ?? 0,
                'marking_type'   => $validated['marking_type'],
            ]);

            // foreach ($question->options as $oldOption) {

            //     if ($oldOption->option_image) {
            //         Storage::disk('public')->delete($oldOption->option_image);
            //     }
            // }

            // $question->options()->delete();

            $oldOptions = $question->options->keyBy('id');

            if (in_array($question->question_type, ['single_choice', 'multiple_choice'])) {

                $correctIndex = $request->correct_option;

                foreach ($request->options ?? [] as $index => $option) {

                    $oldOption = $question->options[$index] ?? null;

                    // keep old image
                    $optionImage = $oldOption?->option_image;

                    // upload new image if selected
                    if (isset($option['image']) && $option['image']) {

                        // delete old image
                        if ($optionImage) {
                            Storage::disk('public')->delete($optionImage);
                        }

                        $optionImage = $option['image']
                            ->store('option_images', 'public');
                    }

                    // update existing option
                    if ($oldOption) {

                        $oldOption->update([
                            'option_text' => $option['text'],
                            'option_image' => $optionImage,
                            'is_correct' =>
                            $question->question_type === 'single_choice'
                                ? ((string)$index === (string)$correctIndex)
                                : isset($option['is_correct']),
                        ]);
                    } else {

                        // create new option
                        $question->options()->create([
                            'option_text' => $option['text'],
                            'option_image' => $optionImage,
                            'is_correct' =>
                            $question->question_type === 'single_choice'
                                ? ((string)$index === (string)$correctIndex)
                                : isset($option['is_correct']),
                        ]);
                    }
                }
            }
        });

        return redirect()
            ->route('questions.index')
            ->with('success', 'Question updated successfully.');
    }

    public function destroy(Question $question)
    {
        DB::transaction(function () use ($question) {

            if ($question->question_image) {
                Storage::disk('public')->delete($question->question_image);
            }

            foreach ($question->options as $option) {

                if ($option->option_image) {
                    Storage::disk('public')->delete($option->option_image);
                }
            }

            $question->options()->delete();

            $question->delete();
        });

        return redirect()
            ->route('questions.index')
            ->with('success', 'Question deleted successfully.');
    }
}
