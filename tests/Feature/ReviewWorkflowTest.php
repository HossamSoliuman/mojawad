<?php

use App\Models\Tilawa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'creator', 'reviewer', 'user'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
});

function userWithRole(string $role): User
{
    return User::factory()->create()->assignRole($role);
}

it('sends a rejected tilawa back to pending when the creator resubmits', function () {
    $creator = userWithRole('creator');
    $tilawa = Tilawa::factory()->rejected('fix the title')->create([
        'uploaded_by' => $creator->id,
    ]);

    $this->actingAs($creator)
        ->put(route('admin.tilawat.update', $tilawa), [
            'qari_id' => $tilawa->qari_id,
            'title_ar' => 'Corrected title',
        ])
        ->assertRedirect(route('admin.tilawat.index'));

    $tilawa->refresh();

    expect($tilawa->review_status)->toBe('pending')
        ->and($tilawa->rejection_note)->toBeNull();

    $this->assertDatabaseHas('tilawa_reviews', [
        'tilawa_id' => $tilawa->id,
        'action' => 'resubmitted',
    ]);
});
