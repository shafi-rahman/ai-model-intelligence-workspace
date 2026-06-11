<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Support;

use App\Modules\Provider\DTOs\Message;

/**
 * The judging rubric (Spec 03). Versioned for reproducibility; builds the judge
 * and consensus prompts and parses their strict-JSON output. Default weights are
 * org-overridable.
 */
final class JudgeRubric
{
    public const VERSION = 'v1';

    /** @var array<string, float> */
    public const DEFAULT_WEIGHTS = [
        'accuracy' => 0.30,
        'completeness' => 0.25,
        'reasoning' => 0.25,
        'structure' => 0.10,
        'creativity' => 0.10,
    ];

    public const METRICS = ['accuracy', 'completeness', 'structure', 'creativity', 'reasoning'];

    /** Tie when the top two overall scores are within this margin (Spec 03 §6). */
    public const TIE_MARGIN = 3;

    /**
     * Build the scoring prompt. Responses are pre-anonymized (A/B/C…) by the caller.
     *
     * @param  array<string, string>  $labeled  letter => response text
     * @return array<int, Message>
     */
    public function scoringMessages(string $prompt, array $labeled): array
    {
        $system = <<<'SYS'
        You are an impartial evaluator of AI responses. Score each response 0-100 on:
        accuracy (factual correctness), completeness (covers all asked-for parts),
        structure (organization/readability), creativity (originality where relevant),
        reasoning (logical soundness). You do not know which model produced which
        response. Respond with ONLY valid JSON, no prose, no code fences, in the form:
        {"scores":[{"response":"A","accuracy":0,"completeness":0,"structure":0,"creativity":0,"reasoning":0,"rationale":"..."}]}
        SYS;

        $body = "Original prompt:\n{$prompt}\n\n";
        foreach ($labeled as $letter => $text) {
            $body .= "Response {$letter}:\n{$text}\n\n";
        }
        $body .= 'Score every response. Output JSON only.';

        return [Message::text('system', $system), Message::text('user', $body)];
    }

    /**
     * @param  array<string, string>  $labeled
     * @return array<int, Message>
     */
    public function consensusMessages(string $prompt, array $labeled): array
    {
        $system = <<<'SYS'
        You synthesize multiple AI responses into one. Respond with ONLY valid JSON:
        {"combined_answer":"...","shared_insights":["..."],"missing_information":["..."]}
        combined_answer: the best single answer. shared_insights: points most responses
        agree on. missing_information: gaps present in some responses or unaddressed.
        SYS;

        $body = "Original prompt:\n{$prompt}\n\n";
        foreach ($labeled as $letter => $text) {
            $body .= "Response {$letter}:\n{$text}\n\n";
        }
        $body .= 'Output JSON only.';

        return [Message::text('system', $system), Message::text('user', $body)];
    }

    /**
     * Extract a JSON object from model output (tolerating stray prose / code fences).
     *
     * @return array<string, mixed>|null
     */
    public function parseJson(string $text): ?array
    {
        $text = trim($text);
        $text = (string) preg_replace('/^```(?:json)?|```$/m', '', $text);

        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end < $start) {
            return null;
        }

        $decoded = json_decode(substr($text, $start, $end - $start + 1), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<string, int>  $scores  metric => 0-100
     * @param  array<string, float>  $weights
     */
    public function overall(array $scores, array $weights): int
    {
        $sum = 0.0;
        foreach ($weights as $metric => $weight) {
            $sum += ($scores[$metric] ?? 0) * $weight;
        }

        return (int) round($sum);
    }
}
