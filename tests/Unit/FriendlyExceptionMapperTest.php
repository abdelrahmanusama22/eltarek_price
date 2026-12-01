<?php

namespace Tests\Unit;

use App\Exceptions\BusinessRuleException;
use App\Support\FriendlyExceptionMapper;
use Filament\Support\Exceptions\Halt;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use PDOException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tests\TestCase;

class FriendlyExceptionMapperTest extends TestCase
{
    private function makeQueryException(string $sqlState, int $driverCode, string $message, bool $unique = false): QueryException
    {
        $pdo = new PDOException($message);
        $pdo->errorInfo = [$sqlState, $driverCode, $message];

        if ($unique) {
            return new UniqueConstraintViolationException('mysql', 'insert into `cars` ...', [], $pdo);
        }

        return new QueryException('mysql', 'delete from `brands` ...', [], $pdo);
    }

    public function test_maps_duplicate_model_sales_code_exception(): void
    {
        $e = $this->makeQueryException(
            '23000',
            1062,
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'BMW-320I-2026' for key 'cars.cars_model_sales_code_unique'",
            unique: true,
        );

        $this->assertTrue(FriendlyExceptionMapper::isHandled($e));

        $mapped = FriendlyExceptionMapper::map($e);

        $this->assertSame(409, $mapped['status']);
        $this->assertSame('danger', $mapped['level']);
        $this->assertSame('model_sales_code', $mapped['field']);
        $this->assertSame('unique_violation_model_sales_code', $mapped['code']);
        $this->assertStringContainsString('BMW-320I-2026', $mapped['body']);
        $this->assertStringContainsString('كود البيع', $mapped['title']);
    }

    public function test_maps_duplicate_email_username_offer_id_and_brand_name(): void
    {
        $cases = [
            ["Duplicate entry 'test@eltarek.com' for key 'users.users_email_unique'", 'email', 'البريد الإلكتروني'],
            ["Duplicate entry 'ahmed' for key 'sales_users.sales_users_username_unique'", 'username', 'اسم المستخدم'],
            ["Duplicate entry 'ramadan_2026' for key 'bulk_offers.bulk_offers_offer_id_unique'", 'offer_id', 'معرّف العرض'],
            ["Duplicate entry 'Audi' for key 'brands.brands_name_unique'", 'name', 'اسم الماركة'],
            ["Duplicate entry 'CRM-99' for key 'cars.cars_crm_id_unique'", 'crm_id', 'CRM'],
        ];

        foreach ($cases as [$sqlMsg, $expectedField, $expectedTitleSnippet]) {
            $e = $this->makeQueryException('23000', 1062, $sqlMsg, unique: true);
            $mapped = FriendlyExceptionMapper::map($e);

            $this->assertSame(409, $mapped['status']);
            $this->assertSame($expectedField, $mapped['field']);
            $this->assertStringContainsString($expectedTitleSnippet, $mapped['title']);
        }
    }

    public function test_maps_foreign_key_and_other_sql_integrity_errors(): void
    {
        // 1451: Cannot delete parent row
        $fkDelete = $this->makeQueryException('23000', 1451, 'Cannot delete or update a parent row: a foreign key constraint fails');
        $mappedDelete = FriendlyExceptionMapper::map($fkDelete);
        $this->assertSame(409, $mappedDelete['status']);
        $this->assertSame('foreign_key_restrict', $mappedDelete['code']);

        // 1452: Missing parent row
        $fkInsert = $this->makeQueryException('23000', 1452, 'Cannot add or update a child row: a foreign key constraint fails');
        $mappedInsert = FriendlyExceptionMapper::map($fkInsert);
        $this->assertSame(422, $mappedInsert['status']);
        $this->assertSame('foreign_key_missing_parent', $mappedInsert['code']);

        // 1406: Data too long
        $tooLong = $this->makeQueryException('22001', 1406, "Data too long for column 'model_name' at row 1");
        $mappedLong = FriendlyExceptionMapper::map($tooLong);
        $this->assertSame(422, $mappedLong['status']);
        $this->assertSame('data_out_of_range', $mappedLong['code']);

        // 1048: Column cannot be null
        $notNull = $this->makeQueryException('23000', 1048, "Column 'brand_id' cannot be null");
        $mappedNull = FriendlyExceptionMapper::map($notNull);
        $this->assertSame(422, $mappedNull['status']);
        $this->assertSame('not_null_violation', $mappedNull['code']);
    }

    public function test_maps_authorization_and_role_exceptions_politely(): void
    {
        $auth = new AuthorizationException('This action is unauthorized.');
        $mappedAuth = FriendlyExceptionMapper::map($auth);
        $this->assertSame(403, $mappedAuth['status']);
        $this->assertSame('warning', $mappedAuth['level']);
        $this->assertStringContainsString('صلاحية', $mappedAuth['title']);

        $spatie = UnauthorizedException::forRoles(['super_admin']);
        $mappedSpatie = FriendlyExceptionMapper::map($spatie);
        $this->assertSame(403, $mappedSpatie['status']);
        $this->assertSame('forbidden_role_or_permission', $mappedSpatie['code']);

        // Preserves explicit Arabic authorization message
        $customArabic = new AccessDeniedHttpException('لا يمكنك تعديل أسعار ماركة غير مسندة لحسابك.');
        $mappedCustom = FriendlyExceptionMapper::map($customArabic);
        $this->assertSame(403, $mappedCustom['status']);
        $this->assertSame('لا يمكنك تعديل أسعار ماركة غير مسندة لحسابك.', $mappedCustom['body']);
    }

    public function test_maps_business_rule_not_found_and_session_expired(): void
    {
        $rule = new BusinessRuleException('لا يمكن تطبيق عرض خصم أكبر من 100%.', 'تجاوز الحد الأقصى', 422, 'value');
        $mappedRule = FriendlyExceptionMapper::map($rule);
        $this->assertSame(422, $mappedRule['status']);
        $this->assertSame('تجاوز الحد الأقصى', $mappedRule['title']);
        $this->assertSame('value', $mappedRule['field']);

        $notFound = new ModelNotFoundException();
        $this->assertSame(404, FriendlyExceptionMapper::map($notFound)['status']);

        $csrf = new TokenMismatchException();
        $this->assertSame(419, FriendlyExceptionMapper::map($csrf)['status']);
    }

    public function test_pass_through_exceptions_are_never_intercepted(): void
    {
        $validation = ValidationException::withMessages(['email' => ['Required']]);
        $auth = new AuthenticationException();
        $halt = new Halt();

        $this->assertTrue(FriendlyExceptionMapper::shouldPassThrough($validation));
        $this->assertFalse(FriendlyExceptionMapper::isHandled($validation));

        $this->assertTrue(FriendlyExceptionMapper::shouldPassThrough($auth));
        $this->assertFalse(FriendlyExceptionMapper::isHandled($auth));

        $this->assertTrue(FriendlyExceptionMapper::shouldPassThrough($halt));
        $this->assertFalse(FriendlyExceptionMapper::isHandled($halt));
    }

    public function test_friendly_error_view_renders_cleanly(): void
    {
        $mapped = FriendlyExceptionMapper::map(new AuthorizationException('Unauthorized'));
        $html = view('errors.friendly', $mapped)->render();

        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString($mapped['title'], $html);
        $this->assertStringContainsString($mapped['body'], $html);
        $this->assertStringContainsString('HTTP 403', $html);
    }
}
