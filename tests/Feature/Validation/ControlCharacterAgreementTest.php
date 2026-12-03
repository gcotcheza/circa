<?php

declare(strict_types=1);

namespace Tests\Feature\Validation;

use Tests\TestCase;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use App\Http\Requests\MealEstimateRequest;
use App\Services\Validation\CaseGenerator;

/**
 * "\v5" in a number box: the validator alone refuses it since Laravel 13.45,
 * a request carrying it is accepted, and the browser is held to the request.
 */
final class ControlCharacterAgreementTest extends TestCase
{
    private const TYPED = ["\x0B5", "\x0C5", "\x005"];

    public function test_a_request_hands_the_rules_the_number_without_the_control_character(): void
    {
        Route::post('/_test/control-characters', static fn (MealEstimateRequest $request): array => $request->validated());

        // TrimStrings would take a leading one off anyway; only the middleware reaches the middle.
        foreach ([["\x0B5", '5'], ["\x0C5", '5'], ["\x005", '5'], ["1\x0B5", '15'], ["1\x005", '15']] as [$typed, $number]) {
            $this->postJson('/_test/control-characters', [
                'uuid'            => (string) Str::uuid(),
                'idempotency_key' => 'control-characters',
                'date'            => '2026-06-15',
                'time'            => '12:30',
                'items'           => [['name' => 'Cappuccino', 'basis' => 'absolute', 'kcal' => $typed]],
            ])->assertOk()->assertJsonPath('items.0.kcal', $number);
        }
    }

    public function test_the_validator_alone_refuses_it_so_the_cases_are_answered_as_posted(): void
    {
        self::assertTrue(Validator::make(['kcal' => "\x0B5"], ['kcal' => 'numeric'])->fails());

        $cases = app(CaseGenerator::class)->generate();

        foreach (self::TYPED as $typed) {
            $case = collect($cases)->first(static fn (array $case): bool => $case['request'] === 'MealEstimateRequest'
                && $case['field'] === 'items.0.kcal'
                && $case['data'] === ['items' => [['kcal' => $typed]]]);

            self::assertIsArray($case, 'no generated case for '.json_encode($typed));
            self::assertNull($case['server'], json_encode($typed).' is the number 5 once the middleware has run');
        }
    }
}
