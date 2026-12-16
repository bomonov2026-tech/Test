<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\HttpException;
use App\Core\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function test_required_and_type_rules_report_field_errors(): void
    {
        try {
            Validator::validate(['username' => '', 'age' => 'x'], [
                'username' => 'required|username',
                'age'      => 'int',
            ]);
            self::fail('422 kutilgan edi');
        } catch (HttpException $e) {
            self::assertSame(422, $e->status);
            self::assertArrayHasKey('username', $e->fields);
            self::assertArrayHasKey('age', $e->fields);
        }
    }

    public function test_validatePresent_does_not_add_missing_keys(): void
    {
        self::assertSame([], Validator::validatePresent([], ['note' => 'nullable|string']));
    }

    public function test_in_rule_rejects_unknown_values(): void
    {
        $this->expectException(HttpException::class);
        Validator::validate(['status' => 'deleted'], ['status' => 'required|in:active,inactive']);
    }
}
