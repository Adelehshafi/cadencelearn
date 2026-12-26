<?php

namespace Tests\Feature;

use App\Contracts\LanguageModel;
use App\Models\Course;
use App\Models\Lesson;
use App\Services\AiTeachingAssistantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssistantTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private Lesson $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        $this->course = $this->course();
        $this->lesson = $this->course->lessons()->create(['title' => 'Speaking, part 2', 'segments' => [
            ['at' => 45, 'term' => 'cue card', 'text' => 'The cue card gives you one topic and four points to cover.'],
            ['at' => 190, 'term' => 'one minute', 'text' => 'You have one minute to prepare, so write key words.'],
            ['at' => 410, 'term' => 'linking words', 'text' => 'Use linking words to connect your points.'],
            ['at' => 655, 'term' => 'past tense', 'text' => 'The past tense carries the story.'],
        ]]);
    }

    /** @param array<string, mixed>|null $reply */
    private function withModel(?array $reply): AiTeachingAssistantService
    {
        $model = $this->mock(LanguageModel::class);
        $model->allows('json')->andReturn($reply);

        return new AiTeachingAssistantService($model);
    }

    public function test_an_answer_names_its_lesson_and_minute(): void
    {
        $this->actingAs($this->course->instructor()->firstOrFail())
            ->postJson("/api/v1/courses/{$this->course->id}/questions", ['question' => 'What is the cue card topic?'])->assertOk()
            ->assertJsonPath('data.citations', [['lesson_id' => $this->lesson->id, 'lesson' => 'Speaking, part 2', 'at' => 45]]);
    }

    public function test_a_question_outside_the_course_gets_no_answer(): void
    {
        $this->assertNull((new AiTeachingAssistantService)->ask($this->course, 'Which bitcoin wallet should I buy?')['answer']);
    }

    public function test_people_outside_the_course_cannot_question_it(): void
    {
        $this->actingAs($this->student())->postJson("/api/v1/courses/{$this->course->id}/questions", ['question' => 'cue card'])->assertForbidden();
    }

    public function test_a_model_is_trusted_only_with_real_citations(): void
    {
        $good = $this->withModel(['answer' => 'One topic.', 'passages' => [0]])->ask($this->course, 'What is the cue card topic?');
        $this->assertSame(['One topic.', 'provider'], [$good['answer'], $good['source']]);

        foreach ([null, ['answer' => 'x', 'passages' => [9]], ['answer' => 'x', 'passages' => []]] as $reply) {
            $this->assertSame('built_in', $this->withModel($reply)->ask($this->course, 'What is the cue card topic?')['source']);
        }
    }

    public function test_every_quiz_question_has_its_own_term_as_the_answer(): void
    {
        $quiz = (new AiTeachingAssistantService)->quiz($this->lesson);

        $this->assertCount(3, $quiz);

        foreach ($quiz as $i => $question) {
            $this->assertCount(4, array_unique($question['options']));
            $this->assertSame($this->lesson->segments[$i]['term'], $question['options'][$question['answer']]);
            $this->assertStringContainsString('_____', $question['question']);
        }
    }
}
