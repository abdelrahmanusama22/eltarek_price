<?php

namespace App\Support;

use App\Exceptions\BusinessRuleException;
use DomainException;
use Filament\Support\Exceptions\Halt;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException as SpatieUnauthorizedException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Centralized translator converting database, authorization, and business-rule
 * exceptions into clear, polite Arabic messages while logging technical details.
 */
class FriendlyExceptionMapper
{
    /**
     * Map of known database unique keys / column names to friendly Arabic guidance.
     *
     * @var array<string, array{field: string, title: string, body: string}>
     */
    private const UNIQUE_KEY_MESSAGES = [
        'model_sales_code' => [
            'field' => 'model_sales_code',
            'title' => 'كود البيع مكرر (Model Sales Code)',
            'body'  => 'كود البيع هذا مسجّل بالفعل لسيارة أخرى في النظام. يرجى تعديل السجل الموجود أو إدخال كود بيع مختلف.',
        ],
        'crm_id' => [
            'field' => 'crm_id',
            'title' => 'معرّف الـ CRM مكرر',
            'body'  => 'رقم الـ CRM المدخل مرتبط بالفعل بسيارة أخرى. يرجى مراجعة الرقم أو تركه فارغاً إذا لم يتم الربط بعد.',
        ],
        'offer_id' => [
            'field' => 'offer_id',
            'title' => 'معرّف العرض المجمع مكرر (Offer ID)',
            'body'  => 'معرّف العرض (Slug) مستخدم بالفعل لعرض آخر. يرجى اختيار معرّف فريد أو تعديل العرض الموجود من شاشة إدارة العروض.',
        ],
        'offer_templates_slug' => [
            'field' => 'slug',
            'title' => 'قالب العرض مسجّل بالفعل',
            'body'  => 'يوجد قالب عرض بنفس المعرّف (Slug) بالفعل. يرجى تغيير اسم القالب أو تعديل القالب الموجود.',
        ],
        'slug' => [
            'field' => 'slug',
            'title' => 'المعرّف (Slug) مكرر',
            'body'  => 'هذه القيمة مستخدمة بالفعل في سجل آخر. يرجى إدخال قيمة مختلفة.',
        ],
        'email' => [
            'field' => 'email',
            'title' => 'البريد الإلكتروني مستخدم بالفعل',
            'body'  => 'هذا البريد الإلكتروني مسجّل بالفعل لحساب آخر. يرجى استخدام بريد إلكتروني مختلف.',
        ],
        'username' => [
            'field' => 'username',
            'title' => 'اسم المستخدم مستخدم بالفعل',
            'body'  => 'اسم المستخدم هذا محجوز بالفعل لحساب آخر. يرجى اختيار اسم مستخدم مختلف.',
        ],
        'brands_name' => [
            'field' => 'name',
            'title' => 'اسم الماركة مكرر',
            'body'  => 'هذه الماركة مسجّلة بالفعل في النظام. يمكنك اختيارها من القائمة أو تعديل بياناتها مباشرة.',
        ],
        'brand_user' => [
            'field' => 'brands',
            'title' => 'الماركة مرتبطة بالمستخدم بالفعل',
            'body'  => 'تم تعيين هذه الماركة لهذا المستخدم مسبقاً ولا يمكن تكرار الربط.',
        ],
        'system_settings_key' => [
            'field' => 'key',
            'title' => 'مفتاح الإعداد مكرر',
            'body'  => 'يوجد إعداد بنفس المفتاح بالفعل. يرجى تعديل الإعداد الموجود بدلاً من إنشاء مفتاح مكرر.',
        ],
        'roles_name' => [
            'field' => 'name',
            'title' => 'اسم الدور (Role) مسجّل بالفعل',
            'body'  => 'يوجد دور بنفس الاسم بالفعل. يرجى اختيار اسم مختلف.',
        ],
        'permissions_name' => [
            'field' => 'name',
            'title' => 'اسم الصلاحية مسجّل بالفعل',
            'body'  => 'توجد صلاحية بنفس الاسم بالفعل.',
        ],
    ];

    /**
     * Exceptions that should ALWAYS pass through Laravel/Livewire/Filament untouched.
     */
    public static function shouldPassThrough(Throwable $e): bool
    {
        return $e instanceof ValidationException
            || $e instanceof AuthenticationException
            || $e instanceof Halt
            || $e instanceof HttpResponseException;
    }

    /**
     * Determine whether this exception should be intercepted and converted
     * into a friendly user message rather than an unhandled 500 error.
     */
    public static function isHandled(Throwable $e): bool
    {
        if (self::shouldPassThrough($e)) {
            return false;
        }

        if (
            $e instanceof UniqueConstraintViolationException
            || $e instanceof QueryException
            || $e instanceof BusinessRuleException
            || $e instanceof DomainException
            || $e instanceof AuthorizationException
            || $e instanceof AccessDeniedHttpException
            || $e instanceof SpatieUnauthorizedException
            || $e instanceof ModelNotFoundException
            || $e instanceof NotFoundHttpException
            || $e instanceof TokenMismatchException
        ) {
            return true;
        }

        if ($e instanceof HttpExceptionInterface && in_array($e->getStatusCode(), [403, 404, 419, 422, 429], true)) {
            return true;
        }

        return false;
    }

    /**
     * Translate a Throwable into a structured friendly Arabic payload.
     *
     * @return array{
     *   title: string,
     *   body: string,
     *   status: int,
     *   level: 'danger'|'warning',
     *   code: string,
     *   field: string|null
     * }
     */
    public static function map(Throwable $e): array
    {
        // 1. Explicit Business / Domain Rule Violations
        if ($e instanceof BusinessRuleException) {
            return [
                'title'  => $e->title,
                'body'   => $e->getMessage(),
                'status' => $e->status,
                'level'  => 'warning',
                'code'   => 'business_rule_violation',
                'field'  => $e->field,
            ];
        }

        if ($e instanceof DomainException) {
            return [
                'title'  => 'تعذّر تنفيذ الإجراء وفقاً لقواعد النظام',
                'body'   => self::hasUsefulMessage($e->getMessage())
                    ? $e->getMessage()
                    : 'لا يمكن إتمام هذا الإجراء بسبب تعارض مع قواعد العمل المعتمدة.',
                'status' => 422,
                'level'  => 'warning',
                'code'   => 'domain_rule_violation',
                'field'  => null,
            ];
        }

        // 2. Database Unique & Integrity Constraint Violations
        if ($e instanceof UniqueConstraintViolationException) {
            return self::mapUniqueViolation($e);
        }

        if ($e instanceof QueryException) {
            return self::mapQueryException($e);
        }

        // 3. Authorization / Role / Permission Restrictions
        if (
            $e instanceof AuthorizationException
            || $e instanceof AccessDeniedHttpException
            || $e instanceof SpatieUnauthorizedException
            || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 403)
        ) {
            return self::mapAuthorizationException($e);
        }

        // 4. Record / Page Not Found
        if (
            $e instanceof ModelNotFoundException
            || $e instanceof NotFoundHttpException
            || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 404)
        ) {
            return [
                'title'  => 'السجل غير موجود',
                'body'   => 'تعذّر العثور على البيانات المطلوبة، ربما تم حذفها أو تعديل رابطها. يرجى تحديث الصفحة.',
                'status' => 404,
                'level'  => 'warning',
                'code'   => 'not_found',
                'field'  => null,
            ];
        }

        // 5. Session / CSRF Token Expired
        if (
            $e instanceof TokenMismatchException
            || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 419)
        ) {
            return [
                'title'  => 'انتهت صلاحية الجلسة',
                'body'   => 'انتهت مهلة الصفحة لأسباب أمنية. يرجى تحديث الصفحة وإعادة المحاولة.',
                'status' => 419,
                'level'  => 'warning',
                'code'   => 'session_expired',
                'field'  => null,
            ];
        }

        // 6. Rate Limiting (429)
        if ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 429) {
            return [
                'title'  => 'محاولات كثيرة متتالية',
                'body'   => 'لقد قمت بعدد كبير من المحاولات في وقت قصير. يرجى الانتظار قليلاً ثم المحاولة مرة أخرى.',
                'status' => 429,
                'level'  => 'warning',
                'code'   => 'too_many_requests',
                'field'  => null,
            ];
        }

        // 7. Safe Generic Fallback (never leak raw SQL or stack traces)
        return [
            'title'  => 'حدث خطأ غير متوقع',
            'body'   => 'تعذّر إتمام العملية حالياً. تم تسجيل التفاصيل الفنية لمراجعتها، يرجى المحاولة مرة أخرى أو التواصل مع الدعم الفني.',
            'status' => 500,
            'level'  => 'danger',
            'code'   => 'internal_error',
            'field'  => null,
        ];
    }

    /**
     * Log full technical exception details to laravel.log while the user sees a friendly message.
     */
    public static function logTechnicalDetails(Throwable $e, array $context = []): void
    {
        $isAuth = $e instanceof AuthorizationException
            || $e instanceof AccessDeniedHttpException
            || $e instanceof SpatieUnauthorizedException
            || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 403);

        $logContext = array_merge([
            'exception' => get_class($e),
            'message'   => $e->getMessage(),
            'code'      => $e->getCode(),
            'user_id'   => auth()->id(),
            'url'       => app()->bound('request') ? request()->fullUrl() : null,
            'method'    => app()->bound('request') ? request()->method() : null,
        ], $context);

        if ($e instanceof QueryException) {
            $logContext['sql'] = $e->getSql();
            $logContext['sql_state'] = $e->errorInfo[0] ?? null;
            $logContext['driver_code'] = $e->errorInfo[1] ?? null;
        }

        if ($isAuth || $e instanceof BusinessRuleException) {
            Log::warning('Handled business/authorization restriction', $logContext);
        } else {
            $logContext['file'] = $e->getFile() . ':' . $e->getLine();
            $logContext['trace'] = $e->getTraceAsString();
            Log::error('Handled database/application exception', $logContext);
        }
    }

    private static function mapUniqueViolation(Throwable $e): array
    {
        $rawMessage = $e->getMessage();
        $lower = strtolower($rawMessage);

        // Extract duplicate value safely from MySQL: Duplicate entry 'VALUE' for key '...'
        $duplicateValue = null;
        if (preg_match("/Duplicate entry '([^']+)' for key/i", $rawMessage, $matches)) {
            $val = trim($matches[1]);
            if ($val !== '' && mb_strlen($val) <= 120) {
                $duplicateValue = $val;
            }
        }

        foreach (self::UNIQUE_KEY_MESSAGES as $needle => $meta) {
            if (str_contains($lower, $needle)) {
                $body = $meta['body'];
                if ($duplicateValue !== null) {
                    $body = "القيمة المدخلة ({$duplicateValue}) مسجّلة بالفعل. " . $body;
                }

                return [
                    'title'  => $meta['title'],
                    'body'   => $body,
                    'status' => 409,
                    'level'  => 'danger',
                    'code'   => 'unique_violation_' . $meta['field'],
                    'field'  => $meta['field'],
                ];
            }
        }

        $fallbackBody = 'توجد بيانات مطابقة مسجّلة بالفعل في النظام ولا يُسمح بتكرارها. يرجى مراجعة الحقول المدخلة أو تعديل السجل الموجود.';
        if ($duplicateValue !== null) {
            $fallbackBody = "القيمة المدخلة ({$duplicateValue}) مسجّلة بالفعل في النظام ولا يُسمح بتكرارها. يرجى مراجعة البيانات أو تعديل السجل الموجود.";
        }

        return [
            'title'  => 'بيانات مكررة غير مسموح بها',
            'body'   => $fallbackBody,
            'status' => 409,
            'level'  => 'danger',
            'code'   => 'unique_violation',
            'field'  => null,
        ];
    }

    private static function mapQueryException(QueryException $e): array
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $lower = strtolower($e->getMessage());

        // Unique / duplicate entry (MySQL 1062, PostgreSQL 23505, SQLite UNIQUE constraint)
        if ($driverCode === 1062 || $sqlState === '23505' || str_contains($lower, 'unique constraint') || str_contains($lower, 'duplicate entry')) {
            return self::mapUniqueViolation($e);
        }

        // Foreign key restrict on delete/update (MySQL 1451)
        if ($driverCode === 1451 || str_contains($lower, 'cannot delete or update a parent row')) {
            return [
                'title'  => 'لا يمكن حذف هذا السجل لارتباطه ببيانات أخرى',
                'body'   => 'هذا السجل مرتبط بسجلات أخرى داخل النظام (مثل سيارات أو أسعار أو عروض). يرجى حذف أو فك ارتباط البيانات التابعة له أولاً.',
                'status' => 409,
                'level'  => 'warning',
                'code'   => 'foreign_key_restrict',
                'field'  => null,
            ];
        }

        // Foreign key missing parent (MySQL 1452)
        if ($driverCode === 1452 || str_contains($lower, 'cannot add or update a child row')) {
            return [
                'title'  => 'عنصر مرجعي غير موجود',
                'body'   => 'أحد العناصر المختارة (مثل الماركة أو السيارة أو الفرع) غير موجود أو تم حذفه مؤخراً. يرجى تحديث الصفحة وإعادة الاختيار.',
                'status' => 422,
                'level'  => 'warning',
                'code'   => 'foreign_key_missing_parent',
                'field'  => null,
            ];
        }

        // Data too long / numeric out of range (MySQL 1406 / 1264)
        if (in_array($driverCode, [1406, 1264], true) || str_contains($lower, 'data too long') || str_contains($lower, 'out of range')) {
            return [
                'title'  => 'قيمة تتجاوز الحد المسموح',
                'body'   => 'أحد الحقول يحتوي على نص أطول من المسموح أو رقم خارج النطاق الصحيح. يرجى مراجعة القيم المدخلة وتقصيرها ثم إعادة المحاولة.',
                'status' => 422,
                'level'  => 'warning',
                'code'   => 'data_out_of_range',
                'field'  => null,
            ];
        }

        // NOT NULL constraint violation (MySQL 1048 / SQLite NOT NULL)
        if ($driverCode === 1048 || str_contains($lower, 'cannot be null') || str_contains($lower, 'not null constraint')) {
            return [
                'title'  => 'حقل إجباري غير مكتمل',
                'body'   => 'هناك حقل مطلوب لم يتم إدخاله. يرجى التأكد من استكمال جميع الحقول الإجبارية ثم إعادة الحفظ.',
                'status' => 422,
                'level'  => 'warning',
                'code'   => 'not_null_violation',
                'field'  => null,
            ];
        }

        // Connection / deadlock / lock timeout (MySQL 2002, 1213, 1205)
        if (in_array($driverCode, [2002, 1213, 1205], true) || $sqlState === 'HY000') {
            return [
                'title'  => 'تعذّر حفظ البيانات مؤقتاً',
                'body'   => 'حدث ضغط مؤقت أو انقطاع قصير في قاعدة البيانات. يرجى إعادة المحاولة بعد بضع ثوانٍ.',
                'status' => 503,
                'level'  => 'danger',
                'code'   => 'database_transient_error',
                'field'  => null,
            ];
        }

        return [
            'title'  => 'تعذّر حفظ التغييرات',
            'body'   => 'حدث خطأ أثناء التعامل مع قاعدة البيانات. يرجى مراجعة البيانات المدخلة والمحاولة مرة أخرى، وقد تم تسجيل التفاصيل للمراجعة الفنية.',
            'status' => 500,
            'level'  => 'danger',
            'code'   => 'database_error',
            'field'  => null,
        ];
    }

    private static function mapAuthorizationException(Throwable $e): array
    {
        $raw = trim($e->getMessage());
        $lower = strtolower($raw);

        // Preserve explicit Arabic messages already crafted by app code
        if ($raw !== '' && preg_match('/\p{Arabic}/u', $raw)) {
            return [
                'title'  => 'غير مصرّح بهذا الإجراء',
                'body'   => $raw,
                'status' => 403,
                'level'  => 'warning',
                'code'   => 'forbidden',
                'field'  => null,
            ];
        }

        // Specific contextual hint for Audit / Activity Logs
        $url = app()->bound('request') ? strtolower(request()->path()) : '';
        if (str_contains($url, 'activity') || str_contains($lower, 'activity')) {
            return [
                'title'  => 'إجراء غير مسموح على سجلات المراجعة',
                'body'   => 'عذراً، لا يُسمح بحذف أو تعديل سجلات المراجعة (Audit Logs) حفاظاً على شفافية سجل التعديلات، أو أن حسابك لا يملك صلاحية عرضها.',
                'status' => 403,
                'level'  => 'warning',
                'code'   => 'forbidden_audit_log',
                'field'  => null,
            ];
        }

        // Spatie role/permission restriction
        if ($e instanceof SpatieUnauthorizedException) {
            return [
                'title'  => 'صلاحية غير كافية',
                'body'   => 'عذراً، دورك الوظيفي الحالي لا يسمح بالوصول إلى هذه الميزة أو تنفيذ هذا الإجراء. يرجى التواصل مع مدير النظام (Super Admin) لطلب الصلاحية.',
                'status' => 403,
                'level'  => 'warning',
                'code'   => 'forbidden_role_or_permission',
                'field'  => null,
            ];
        }

        return [
            'title'  => 'عذراً، لا تملك صلاحية تنفيذ هذا الإجراء',
            'body'   => 'هذا الإجراء مقصور على صلاحيات أو ماركات محددة غير متاحة لحسابك الحالي. يرجى مراجعة مدير النظام (Super Admin) إذا كنت تعتقد أنك بحاجة لهذه الصلاحية.',
            'status' => 403,
            'level'  => 'warning',
            'code'   => 'forbidden',
            'field'  => null,
        ];
    }

    private static function hasUsefulMessage(string $message): bool
    {
        $trimmed = trim($message);

        return $trimmed !== '' && ! str_contains(strtolower($trimmed), 'sqlstate');
    }
}
