<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->boolean('is_admin')->default(false));
        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->string('title', 100);
            $t->string('client', 100);
            $t->foreignId('user_id')->constrained();
            $t->date('due')->index();
            $t->unsignedTinyInteger('progress')->default(0);
            $t->unsignedInteger('amount');
            $t->date('completed_on')->nullable()->index();
            $t->text('memo')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_admin'));
    }
};
