<?php

namespace Tests\Feature;

use App\Filament\Widgets\RecentSalesProfileUpdatesWidget;
use App\Livewire\Sales\Profile;
use App\Models\Branch;
use App\Models\SalesUser;
use App\Models\User;
use App\Services\SalesProfileUpdateRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SalesProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $nasrCity;

    protected Branch $maadi;

    protected User $superAdmin;

    protected SalesUser $salesUser;

    protected SalesUser $otherSalesUser;

    protected function setUp(): void
    {
        parent::setUp();

        $guard = config('auth.defaults.guard', 'web');
        $superAdminRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => $guard]);

        $this->superAdmin = User::factory()->create([
            'name' => 'System Admin',
        ]);
        $this->superAdmin->assignRole($superAdminRole);

        $this->nasrCity = Branch::create(['name' => 'فرع مدينة نصر']);
        $this->maadi    = Branch::create(['name' => 'فرع المعادي']);

        $this->salesUser = SalesUser::forceCreate([
            'name'        => 'Ahmed Hassan',
            'email'       => 'ahmed@eltarek.test',
            'username'    => 'ahmed_h',
            'phone'       => '01011112222',
            'branch_id'   => $this->nasrCity->id,
            'password'    => 'password123',
            'is_approved' => true,
        ]);

        $this->otherSalesUser = SalesUser::forceCreate([
            'name'        => 'Sara Ali',
            'email'       => 'sara@eltarek.test',
            'username'    => 'sara_a',
            'phone'       => '01099998888',
            'branch_id'   => $this->maadi->id,
            'password'    => 'password123',
            'is_approved' => true,
        ]);
    }

    public function test_guest_is_redirected_and_authenticated_sales_user_can_view_profile_and_nav_link(): void
    {
        $this->get(route('sales.profile'))
            ->assertRedirect(route('sales.login'));

        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.dashboard'))
            ->assertOk()
            ->assertSee(route('sales.profile'));

        $this->actingAs($this->salesUser, 'sales')
            ->get(route('sales.profile'))
            ->assertOk()
            ->assertSee(__('sales.profile.title'))
            ->assertSee('Ahmed Hassan')
            ->assertSee('ahmed@eltarek.test')
            ->assertSee('فرع مدينة نصر');
    }

    public function test_sales_user_profile_update_persists_records_activity_notifies_admin_and_surfaces_on_dashboard(): void
    {
        $this->actingAs($this->salesUser, 'sales');

        Livewire::test(Profile::class)
            ->set('name', '  Ahmed Mohamed Hassan  ')
            ->set('email', '  AHMED.NEW@ELTAREK.TEST  ')
            ->set('username', '  ahmed_updated  ')
            ->set('phone', '  01055556666  ')
            ->set('branch_id', $this->maadi->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee(__('sales.profile.msg_saved'));

        // 1. Persisted & normalized cleanly on SalesUser without altering is_approved
        $fresh = $this->salesUser->fresh();
        $this->assertSame('Ahmed Mohamed Hassan', $fresh->name);
        $this->assertSame('ahmed.new@eltarek.test', $fresh->email);
        $this->assertSame('ahmed_updated', $fresh->username);
        $this->assertSame('01055556666', $fresh->phone);
        $this->assertSame($this->maadi->id, $fresh->branch_id);
        $this->assertTrue($fresh->is_approved);

        // 2. Activity log recorded with before/after diff & human-readable branch names
        $activity = Activity::where('log_name', SalesProfileUpdateRecorder::LOG_NAME)->latest()->first();
        $this->assertNotNull($activity);
        $this->assertSame('profile_updated', $activity->event);
        $this->assertSame($this->salesUser->id, $activity->subject_id);
        $this->assertSame('Ahmed Hassan', $activity->properties['old']['name']);
        $this->assertSame('Ahmed Mohamed Hassan', $activity->properties['attributes']['name']);
        $this->assertSame('ahmed@eltarek.test', $activity->properties['old']['email']);
        $this->assertSame('ahmed.new@eltarek.test', $activity->properties['attributes']['email']);
        $this->assertSame('فرع مدينة نصر', $activity->properties['changes']['branch_id']['old_display']);
        $this->assertSame('فرع المعادي', $activity->properties['changes']['branch_id']['new_display']);

        // 3. Filament database notification created for super_admin with Arabic summary & edit link
        $this->assertSame(1, $this->superAdmin->notifications()->count());
        $dbNotif = $this->superAdmin->notifications()->first();
        $data = $dbNotif->data;
        $this->assertStringContainsString('تحديث ملف مندوب المبيعات', $data['title'] ?? '');
        $this->assertStringContainsString('Ahmed Mohamed Hassan', $data['title'] ?? '');
        $this->assertStringContainsString('الاسم: Ahmed Hassan ← Ahmed Mohamed Hassan', $data['body'] ?? '');
        $this->assertStringContainsString('البريد الإلكتروني: ahmed@eltarek.test ← ahmed.new@eltarek.test', $data['body'] ?? '');
        $this->assertStringContainsString('الفرع: فرع مدينة نصر ← فرع المعادي', $data['body'] ?? '');

        // 4. Admin Dashboard Widget surfaces the update cleanly
        $this->actingAs($this->superAdmin, 'web');
        Livewire::test(RecentSalesProfileUpdatesWidget::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$activity])
            ->assertSee('Ahmed Mohamed Hassan')
            ->assertSee('فرع المعادي');
    }

    public function test_profile_validation_blocks_invalid_or_duplicate_email_and_noop_save_does_not_spam(): void
    {
        $this->actingAs($this->salesUser, 'sales');

        // 1. Invalid email & empty name
        Livewire::test(Profile::class)
            ->set('name', '   ')
            ->set('email', 'not-an-email')
            ->call('save')
            ->assertHasErrors(['name', 'email']);

        // 2. Duplicate email & duplicate username owned by another SalesUser
        Livewire::test(Profile::class)
            ->set('email', 'SARA@ELTAREK.TEST')
            ->set('username', 'sara_a')
            ->call('save')
            ->assertHasErrors(['email', 'username']);

        $this->assertSame(0, Activity::where('log_name', SalesProfileUpdateRecorder::LOG_NAME)->count());
        $this->assertSame(0, $this->superAdmin->notifications()->count());

        // 3. No-op save (same values with whitespace/case differences) creates ZERO notifications or logs
        Livewire::test(Profile::class)
            ->set('name', '  Ahmed Hassan  ')
            ->set('email', '  AHMED@ELTAREK.TEST  ')
            ->set('username', '  ahmed_h  ')
            ->set('phone', '  01011112222  ')
            ->set('branch_id', $this->nasrCity->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee(__('sales.profile.msg_no_changes'));

        $this->assertSame(0, Activity::where('log_name', SalesProfileUpdateRecorder::LOG_NAME)->count());
        $this->assertSame(0, $this->superAdmin->notifications()->count());
    }

    public function test_sales_user_can_change_password_and_notifies_admin_without_exposing_password_values(): void
    {
        $this->actingAs($this->salesUser, 'sales');

        $newPlain = 'NewStrongPass2026';

        Livewire::test(Profile::class)
            ->set('current_password', 'password123')
            ->set('new_password', $newPlain)
            ->set('new_password_confirmation', $newPlain)
            ->call('updatePassword')
            ->assertHasNoErrors()
            ->assertSet('current_password', '')
            ->assertSet('new_password', '')
            ->assertSet('new_password_confirmation', '')
            ->assertSee(__('sales.profile.msg_password_updated'));

        // 1. New hashed password saved & authenticates cleanly
        $fresh = $this->salesUser->fresh();
        $this->assertTrue(Hash::check($newPlain, $fresh->password));
        $this->assertFalse(Hash::check('password123', $fresh->password));
        $this->assertTrue(Auth::guard('sales')->validate([
            'email'    => $fresh->email,
            'password' => $newPlain,
        ]));

        // 2. Activity log records password_updated WITHOUT any plain-text or hashed password values
        $activity = Activity::where('log_name', SalesProfileUpdateRecorder::LOG_NAME)->latest()->first();
        $this->assertNotNull($activity);
        $this->assertSame('password_updated', $activity->event);
        $serializedProps = json_encode($activity->properties);
        $this->assertStringNotContainsString('password123', $serializedProps);
        $this->assertStringNotContainsString($newPlain, $serializedProps);
        $this->assertStringNotContainsString($fresh->password, $serializedProps);

        // 3. Admin database notification delivered cleanly without exposing password values
        $this->assertSame(1, $this->superAdmin->notifications()->count());
        $dbNotif = $this->superAdmin->notifications()->first();
        $serializedNotif = json_encode($dbNotif->data);
        $this->assertStringContainsString('تغيير كلمة مرور مندوب المبيعات', $dbNotif->data['title'] ?? '');
        $this->assertStringNotContainsString('password123', $serializedNotif);
        $this->assertStringNotContainsString($newPlain, $serializedNotif);
        $this->assertStringNotContainsString($fresh->password, $serializedNotif);

        // 4. Admin Dashboard widget renders the password change entry safely
        $this->actingAs($this->superAdmin, 'web');
        Livewire::test(RecentSalesProfileUpdatesWidget::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$activity])
            ->assertSee('كلمة المرور')
            ->assertDontSee($newPlain);
    }

    public function test_change_password_validation_blocks_wrong_current_weak_mismatched_or_same_password(): void
    {
        $this->actingAs($this->salesUser, 'sales');

        // 1. Wrong current password
        Livewire::test(Profile::class)
            ->set('current_password', 'WrongPass999')
            ->set('new_password', 'ValidNewPass2026')
            ->set('new_password_confirmation', 'ValidNewPass2026')
            ->call('updatePassword')
            ->assertHasErrors(['current_password']);

        // 2. Weak password (too short / missing numbers) & mismatched confirmation
        Livewire::test(Profile::class)
            ->set('current_password', 'password123')
            ->set('new_password', 'short')
            ->set('new_password_confirmation', 'different')
            ->call('updatePassword')
            ->assertHasErrors(['new_password']);

        // 3. Same as current password
        Livewire::test(Profile::class)
            ->set('current_password', 'password123')
            ->set('new_password', 'password123')
            ->set('new_password_confirmation', 'password123')
            ->call('updatePassword')
            ->assertHasErrors(['new_password']);

        // Original password remains completely intact & zero notifications/logs created
        $this->assertTrue(Hash::check('password123', $this->salesUser->fresh()->password));
        $this->assertSame(0, Activity::where('log_name', SalesProfileUpdateRecorder::LOG_NAME)->count());
        $this->assertSame(0, $this->superAdmin->notifications()->count());
    }
}
