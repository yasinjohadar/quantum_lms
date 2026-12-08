<?php

use App\Models\GamificationNotification;
use App\Models\Lesson;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Stage;
use App\Models\Subject;
use App\Models\SubjectSection;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite migrations are incompatible; run with MySQL.');
    }

    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    foreach (['lesson-toggle-status', 'lesson-edit'] as $name) {
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }
});

function toggleCurriculum(): array
{
    $suffix = uniqid();
    $stage = Stage::create(['name' => 'Stage '.$suffix, 'slug' => 'stage-'.$suffix, 'order' => 1, 'is_active' => true]);
    $class = SchoolClass::create(['name' => 'Class '.$suffix, 'slug' => 'class-'.$suffix, 'stage_id' => $stage->id, 'order' => 1, 'is_active' => true]);
    $subject = Subject::create(['name' => 'Subject '.$suffix, 'slug' => 'subject-'.$suffix, 'class_id' => $class->id, 'order' => 1, 'is_active' => true, 'display_in_class' => true]);
    $section = SubjectSection::create(['subject_id' => $subject->id, 'title' => 'Section '.$suffix, 'order' => 1, 'is_active' => true]);
    $unit = Unit::create(['section_id' => $section->id, 'title' => 'Unit '.$suffix, 'order' => 1, 'is_active' => true]);

    return compact('subject', 'section', 'unit');
}

function hiddenLesson(Unit $unit, string $title = 'Lesson'): Lesson
{
    return Lesson::create([
        'unit_id' => $unit->id,
        'section_id' => $unit->section_id,
        'title' => $title.' '.uniqid(),
        'order' => 1,
        'is_active' => false,
        'review_status' => Lesson::REVIEW_STATUS_DRAFT,
    ]);
}

function teacherWith(array $permissions): User
{
    $role = Role::create([
        'name' => 'toggle-teacher-'.uniqid(),
        'guard_name' => 'web',
        'dashboard_type' => 'admin',
        'staff_profile' => 'teacher',
    ]);
    $role->syncPermissions($permissions);
    $teacher = User::factory()->create(['is_active' => true]);
    $teacher->assignRole($role);

    return $teacher;
}

function enrollStudent(Subject $subject): User
{
    $student = User::factory()->create(['is_active' => true]);
    $subject->students()->attach($student->id, ['status' => 'active', 'enrolled_at' => now()]);

    return $student;
}

test('teacher with permission activates a lesson in an assigned subject directly', function () {
    ['subject' => $subject, 'unit' => $unit] = toggleCurriculum();
    $lesson = hiddenLesson($unit);
    $teacher = teacherWith(['lesson-toggle-status']);
    $teacher->assignedSubjects()->attach($subject->id, ['assigned_by' => $teacher->id, 'assigned_at' => now()]);

    $this->actingAs($teacher)
        ->postJson(route('admin.lessons.toggle-status', $lesson), ['is_active' => true])
        ->assertOk()
        ->assertJsonPath('lesson.is_active', true);

    $lesson->refresh();
    expect($lesson->is_active)->toBeTrue();
    expect($lesson->review_status)->toBe(Lesson::REVIEW_STATUS_APPROVED);
});

test('hiding a lesson sets it back to draft', function () {
    ['subject' => $subject, 'unit' => $unit] = toggleCurriculum();
    $lesson = hiddenLesson($unit);
    $lesson->update(['is_active' => true, 'review_status' => Lesson::REVIEW_STATUS_APPROVED]);
    $teacher = teacherWith(['lesson-toggle-status']);
    $teacher->assignedSubjects()->attach($subject->id, ['assigned_by' => $teacher->id, 'assigned_at' => now()]);

    $this->actingAs($teacher)
        ->postJson(route('admin.lessons.toggle-status', $lesson), ['is_active' => false])
        ->assertOk();

    $lesson->refresh();
    expect($lesson->is_active)->toBeFalse();
    expect($lesson->review_status)->toBe(Lesson::REVIEW_STATUS_DRAFT);
});

test('teacher without the permission is forbidden', function () {
    ['subject' => $subject, 'unit' => $unit] = toggleCurriculum();
    $lesson = hiddenLesson($unit);
    $teacher = teacherWith(['lesson-edit']);
    $teacher->assignedSubjects()->attach($subject->id, ['assigned_by' => $teacher->id, 'assigned_at' => now()]);

    $this->actingAs($teacher)
        ->postJson(route('admin.lessons.toggle-status', $lesson), ['is_active' => true])
        ->assertForbidden();

    expect($lesson->fresh()->is_active)->toBeFalse();
});

test('teacher with the permission cannot toggle a lesson outside assigned subjects', function () {
    ['unit' => $unit] = toggleCurriculum();
    $lesson = hiddenLesson($unit);
    $teacher = teacherWith(['lesson-toggle-status']);

    $this->actingAs($teacher)
        ->postJson(route('admin.lessons.toggle-status', $lesson), ['is_active' => true])
        ->assertForbidden();

    expect($lesson->fresh()->is_active)->toBeFalse();
});

test('sync mirror lessons are rejected', function () {
    ['subject' => $subject, 'unit' => $unit] = toggleCurriculum();
    $source = hiddenLesson($unit, 'Source');
    $mirror = hiddenLesson($unit, 'Mirror');
    $mirror->forceFill(['cloned_from_lesson_id' => $source->id])->saveQuietly();
    $teacher = teacherWith(['lesson-toggle-status']);
    $teacher->assignedSubjects()->attach($subject->id, ['assigned_by' => $teacher->id, 'assigned_at' => now()]);

    $this->actingAs($teacher)
        ->postJson(route('admin.lessons.toggle-status', $mirror), ['is_active' => true])
        ->assertStatus(422);
});

test('bulk activation updates allowed lessons, skips out-of-scope ones, and sends one notification per student', function () {
    ['subject' => $subject, 'unit' => $unit] = toggleCurriculum();
    ['unit' => $otherUnit] = toggleCurriculum();
    $a = hiddenLesson($unit, 'A');
    $b = hiddenLesson($unit, 'B');
    $c = hiddenLesson($unit, 'C');
    $outside = hiddenLesson($otherUnit, 'Outside');

    $teacher = teacherWith(['lesson-toggle-status']);
    $teacher->assignedSubjects()->attach($subject->id, ['assigned_by' => $teacher->id, 'assigned_at' => now()]);
    $student = enrollStudent($subject);

    $this->actingAs($teacher)
        ->postJson(route('admin.lessons.bulk-toggle-status'), [
            'ids' => [$a->id, $b->id, $c->id, $outside->id],
            'is_active' => true,
        ])
        ->assertOk()
        ->assertJsonPath('skipped', 1)
        ->assertJsonCount(3, 'lessons');

    foreach ([$a, $b, $c] as $lesson) {
        expect($lesson->fresh()->is_active)->toBeTrue();
        expect($lesson->fresh()->review_status)->toBe(Lesson::REVIEW_STATUS_APPROVED);
    }
    expect($outside->fresh()->is_active)->toBeFalse();

    expect(GamificationNotification::where('user_id', $student->id)->where('type', 'student_lesson_available')->count())->toBe(1);
});

test('subject page shows toggle button, checkboxes and bulk bar only with the permission', function () {
    ['subject' => $subject, 'unit' => $unit] = toggleCurriculum();
    $lesson = hiddenLesson($unit);

    $withPermission = teacherWith(['lesson-toggle-status', 'lesson-edit']);
    $withPermission->assignedSubjects()->attach($subject->id, ['assigned_by' => $withPermission->id, 'assigned_at' => now()]);

    $this->actingAs($withPermission)
        ->get(route('admin.subjects.show', $subject))
        ->assertOk()
        ->assertSee('lesson-toggle-status-switch', false)
        ->assertSee(route('admin.lessons.toggle-status', $lesson), false)
        ->assertSee('lesson-bulk-check-all', false)
        ->assertSee('lessonBulkStatusBar', false);

    $without = teacherWith(['lesson-edit']);
    $without->assignedSubjects()->attach($subject->id, ['assigned_by' => $without->id, 'assigned_at' => now()]);

    $this->actingAs($without)
        ->get(route('admin.subjects.show', $subject))
        ->assertOk()
        ->assertDontSee('lesson-toggle-status-switch', false)
        ->assertDontSee('lessonBulkStatusBar', false);
});

test('bulk request with only out-of-scope lessons returns 422', function () {
    ['unit' => $unit] = toggleCurriculum();
    $lesson = hiddenLesson($unit);
    $teacher = teacherWith(['lesson-toggle-status']);

    $this->actingAs($teacher)
        ->postJson(route('admin.lessons.bulk-toggle-status'), ['ids' => [$lesson->id], 'is_active' => true])
        ->assertStatus(422);
});
