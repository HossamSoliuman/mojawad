<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `day` and `hour` are kept in the timezone the admin reads the numbers in,
     * so grouping by them is the same query on SQLite and PostgreSQL. `country`
     * is repeated on pages and events so filtering by it needs no join.
     */
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->uuid('key')->unique();
            $table->uuid('visitor')->index();
            $table->boolean('is_returning')->default(false);
            $table->char('country', 2)->nullable();
            $table->string('device', 10);
            $table->string('os', 30)->nullable();
            $table->string('browser', 30)->nullable();
            $table->string('source', 80);
            $table->string('campaign', 80)->nullable();
            $table->string('landing_path');
            $table->unsignedInteger('pages')->default(0);
            $table->unsignedInteger('plays')->default(0);
            $table->unsignedInteger('active_seconds')->default(0);
            $table->unsignedInteger('listen_seconds')->default(0);
            $table->date('day');
            $table->unsignedTinyInteger('hour');
            $table->unsignedTinyInteger('local_hour')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('last_seen_at')->index();

            $table->index(['day', 'country']);
        });

        Schema::create('page_views', function (Blueprint $table) {
            $table->id();
            $table->uuid('key')->unique();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->char('country', 2)->nullable();
            $table->string('device', 10);
            $table->string('path');
            $table->boolean('soft')->default(false);
            $table->unsignedInteger('active_seconds')->default(0);
            $table->unsignedInteger('ready_ms')->nullable();
            $table->unsignedInteger('ttfb_ms')->nullable();
            $table->unsignedInteger('fcp_ms')->nullable();
            $table->unsignedInteger('lcp_ms')->nullable();
            $table->unsignedInteger('inp_ms')->nullable();
            $table->decimal('cls', 6, 3)->nullable();
            $table->date('day');
            $table->timestamp('viewed_at');

            $table->index(['day', 'path']);
        });

        Schema::create('visit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->char('country', 2)->nullable();
            $table->string('name', 20);
            $table->foreignId('tilawa_id')->nullable()->constrained('tilawat')->cascadeOnDelete();
            $table->string('label', 190)->nullable();
            $table->string('path')->nullable();
            $table->unsignedInteger('value')->nullable();
            $table->date('day');
            $table->timestamp('happened_at');

            $table->index(['day', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_events');
        Schema::dropIfExists('page_views');
        Schema::dropIfExists('visits');
    }
};
