<?php

namespace Tests\Feature\Sales;

use App\Models\Area;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Profil Saya untuk panel Sales & Logistik. */
class OwnProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_and_logistik_open_and_update_own_profile(): void
    {
        $area = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $users = [
            'sales' => User::factory()->withArea($area)->create(['name' => 'Deden Saputra', 'username' => 'deden']),
            'logistik' => User::factory()->logistik()->create(['name' => 'Budi Gudang', 'username' => 'budi.gudang']),
        ];

        foreach ($users as $panel => $user) {
            // Sesi baru per pengguna (ganti password menyimpan hash password di sesi).
            $this->flushSession();
            $this->actingAs($user)->get(route($panel.'.profile.edit'))
                ->assertOk()
                ->assertSee('Profil Saya')
                ->assertSee($user->name)
                ->assertSee($panel === 'sales' ? 'Kota Mojokerto' : 'Semua area')
                ->assertSee('data-testid="own-readonly"', false);

            // Hanya panggilan, email, HP yang tersimpan; nama lengkap & username diabaikan.
            $this->actingAs($user)->patch(route($panel.'.profile.update'), [
                'nickname' => 'Panggilan', 'email' => $panel.'@contoh.id', 'phone' => '0812-3456-7890',
                'name' => 'Ganti Nama', 'username' => 'ganti.username',
            ])->assertRedirect(route($panel.'.profile.edit'))->assertSessionHas('success');

            $user->refresh();
            $this->assertSame('Panggilan', $user->nickname);
            $this->assertSame($panel.'@contoh.id', $user->email);
            $this->assertSame('081234567890', $user->phone);
            $this->assertNotSame('Ganti Nama', $user->name);
            $this->assertNotSame('ganti.username', $user->username);

            // Ganti password.
            $this->actingAs($user)->put(route($panel.'.profile.password'), [
                'current_password' => 'password', 'password' => 'passwordbaru123', 'password_confirmation' => 'passwordbaru123',
            ])->assertRedirect(route($panel.'.profile.edit'));
            $this->assertTrue(Hash::check('passwordbaru123', $user->fresh()->password));
        }

        // Profil Saya ada di menu panel masing-masing; profil panel lain ditolak.
        $this->flushSession();
        $this->actingAs($users['sales'])->get(route('sales.dashboard'))->assertSee(route('sales.profile.edit'), false);
        $this->actingAs($users['sales'])->get(route('logistik.profile.edit'))->assertForbidden();

        $this->flushSession();
        $this->actingAs($users['logistik'])->get(route('logistik.dashboard'))->assertSee(route('logistik.profile.edit'), false);
        $this->actingAs($users['logistik'])->get(route('sales.profile.edit'))->assertForbidden();
    }

    public function test_email_must_be_unique_and_phone_valid(): void
    {
        User::factory()->create(['email' => 'dipakai@contoh.id']);
        $sales = User::factory()->create();

        $this->actingAs($sales)->from(route('sales.profile.edit'))
            ->patch(route('sales.profile.update'), ['email' => 'dipakai@contoh.id', 'phone' => '12345'])
            ->assertSessionHasErrorsIn('updateProfile', ['email', 'phone']);
    }
}
