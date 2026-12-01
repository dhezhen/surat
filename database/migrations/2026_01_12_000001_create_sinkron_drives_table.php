<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tanpa foreign key: catatan harus tetap ada setelah surat masuk dihapus permanen,
        // agar salinannya di Drive masih bisa dipindahkan.
        Schema::create('sinkron_drives', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 10);
            $table->unsignedBigInteger('surat_id');
            $table->string('drive_file_id')->nullable();
            $table->string('nama')->nullable();
            $table->string('folder', 500)->nullable();
            $table->string('sidik', 64)->nullable();
            $table->string('status', 20)->default('menunggu')->index();
            $table->text('galat')->nullable();
            $table->timestamp('disinkron_at')->nullable();
            $table->timestamps();

            $table->unique(['jenis', 'surat_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sinkron_drives');
    }
};
