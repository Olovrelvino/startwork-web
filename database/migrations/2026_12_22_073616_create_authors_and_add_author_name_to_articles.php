<?php

use App\Author;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Author::save(Author::DEFAULT);

        Schema::table('articles', function (Blueprint $table): void {
            $table->string('author_name')->default(Author::DEFAULT)->after('author_id');
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropColumn('author_name');
        });
        Schema::dropIfExists('authors');
    }
};
