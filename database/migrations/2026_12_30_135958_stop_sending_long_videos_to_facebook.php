<?php

use App\Models\Channel;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $facebook = Channel::query()->where('key', 'facebook')->first();

        $facebook?->update(['accepts' => array_values(array_diff($facebook->accepts ?? [], ['long_video']))]);
    }

    public function down(): void
    {
        $facebook = Channel::query()->where('key', 'facebook')->first();

        $facebook?->update(['accepts' => array_values(array_unique(['long_video', ...($facebook->accepts ?? [])]))]);
    }
};
