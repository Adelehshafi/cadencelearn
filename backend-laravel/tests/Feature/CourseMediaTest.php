<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CourseMediaTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";

    private Course $course;

    private User $instructor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['cadence.media.chunk_bytes' => 30]);
        $this->course = $this->course();
        $this->instructor = $this->course->instructor()->firstOrFail();
        $this->actingAs($this->instructor);
    }

    private function begin(string $name = 'lesson.pdf', string $content = self::PDF): string
    {
        return $this->postJson("/api/v1/courses/{$this->course->id}/files", ['name' => $name, 'size' => strlen($content)])->assertCreated()->json('data.id');
    }

    private function send(string $id, int $index, string $content = self::PDF): void
    {
        $this->post("/api/v1/files/{$id}/chunks/{$index}", ['chunk' => UploadedFile::fake()->createWithContent('part', str_split($content, 30)[$index])])->assertOk();
    }

    private function upload(string $name = 'lesson.pdf', string $content = self::PDF): string
    {
        $id = $this->begin($name, $content);

        foreach (array_keys(str_split($content, 30)) as $index) {
            $this->send($id, $index, $content);
        }

        return $id;
    }

    public function test_a_paused_upload_continues_with_the_missing_parts(): void
    {
        $id = $this->begin();
        $this->send($id, 2);
        $this->send($id, 0);

        $this->getJson("/api/v1/files/{$id}/progress")->assertExactJson(['received' => [0, 2], 'chunk_count' => 3]);
        $this->postJson("/api/v1/files/{$id}/complete")->assertConflict()->assertJsonPath('received', [0, 2]);

        $this->send($id, 1);
        $this->postJson("/api/v1/files/{$id}/complete")->assertOk()->assertJsonPath('data.sha256', hash('sha256', self::PDF));
        $this->assertSame([], Storage::disk('local')->allFiles('uploads'));
    }

    /** @return array<string, array{string}> */
    public static function dangerousNames(): array
    {
        return ['php' => ['shell.php'], 'double' => ['shell.php.pdf'], 'capitals' => ['shell.PhP'], 'path' => ['../../public/shell.phtml'], 'svg' => ['x.svg'], 'none' => ['shell'], 'control' => ["a\0.pdf"]];
    }

    #[DataProvider('dangerousNames')]
    public function test_dangerous_names_get_422(string $name): void
    {
        $this->postJson("/api/v1/courses/{$this->course->id}/files", ['name' => $name, 'size' => 10])
            ->assertUnprocessable()->assertJsonPath('code', 'FILE_TYPE_NOT_ALLOWED');
        $this->assertDatabaseCount('course_files', 0);
    }

    public function test_php_code_inside_a_pdf_name_is_found_and_deleted(): void
    {
        $id = $this->upload(content: '<?php system($_GET["c"]); // only the name says pdf');

        $this->postJson("/api/v1/files/{$id}/complete")->assertUnprocessable()->assertJsonPath('code', 'CONTENT_MISMATCH');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('course_files', 0);
    }

    public function test_a_download_link_expires_and_works_for_one_person(): void
    {
        $id = $this->upload();
        $this->postJson("/api/v1/files/{$id}/complete")->assertOk();
        $student = $this->student();
        $classmate = $this->student();
        $this->course->students()->attach([$student->id, $classmate->id]);

        $url = $this->actingAs($student)->postJson("/api/v1/files/{$id}/link")->assertOk()->assertJsonPath('data.expires_in', 300)->json('data.url');

        $this->assertSame(self::PDF, $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->streamedContent());
        $this->get($url.'0')->assertForbidden();
        $this->actingAs($classmate)->get($url)->assertForbidden();
        $this->travel(301)->seconds();
        $this->actingAs($student)->get($url)->assertForbidden();
    }

    public function test_students_who_have_not_paid_and_other_instructors_are_kept_out(): void
    {
        $id = $this->upload();
        $this->postJson("/api/v1/files/{$id}/complete")->assertOk();

        foreach ([$this->student(), $this->person(Role::Instructor)] as $stranger) {
            $this->actingAs($stranger)->getJson("/api/v1/courses/{$this->course->id}/files")->assertForbidden();
            $this->postJson("/api/v1/files/{$id}/link")->assertForbidden();
            $this->deleteJson("/api/v1/files/{$id}")->assertForbidden();
            $this->postJson("/api/v1/courses/{$this->course->id}/files", ['name' => 'a.pdf', 'size' => 10])->assertForbidden();
        }

        // Paying gives access to the files, not control over them.
        $student = $this->student();
        $this->course->students()->attach($student->id);
        $this->actingAs($student)->getJson("/api/v1/courses/{$this->course->id}/files")->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.path');
        $this->deleteJson("/api/v1/files/{$id}")->assertForbidden();
    }
}
