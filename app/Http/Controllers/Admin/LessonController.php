<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\Module;
use App\Support\SafeUploadValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LessonController extends Controller
{
    public function store(Request $request, Module $module)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'summary' => 'nullable|string',
            'content' => 'nullable|string',
        ]);

        $lesson = new Lesson;
        $lesson->course_id = $module->curso_id;
        $lesson->module_id = $module->id;
        $lesson->title = $validated['title'];
        $lesson->slug = Str::slug($validated['title']).'-'.time();
        $lesson->summary = $validated['summary'];
        $lesson->content = $validated['content'];
        $nextPos = max((int) $module->lessons()->max('posicion'), $module->lessons()->count()) + 1;
        $lesson->position = $nextPos;
        $lesson->save();

        return back()->with('success', 'Lección creada con éxito');
    }

    public function update(Request $request, Lesson $lesson)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'summary' => 'nullable|string',
            'content' => 'nullable|string',
            'position' => 'nullable|integer',
            'is_active' => 'boolean',
            'image' => 'nullable|file|mimes:jpeg,png,jpg,gif,webp|max:5120',
        ]);

        $lesson->update(collect($validated)->except('image')->toArray());

        if ($request->hasFile('image')) {
            $lesson->image = SafeUploadValidator::storeSanitizedImage($request->file('image'), 'lessons', 'public', 'image');
            $lesson->save();
        }

        return back()->with('success', 'Lección actualizada');
    }

    public function destroy(Lesson $lesson)
    {
        $lesson->delete();

        return back()->with('success', 'Lección eliminada');
    }
}
