<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AlterAuditRispTes extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('AuditRisposteTeste', function (Blueprint $table) {
            $table->dropColumn('id');
        });

        Schema::table('AuditRisposteTeste', function (Blueprint $table) {
            $table->integer('id')->unsigned()->autoIncrement();
            $table->text('conclusioni');
        });
        // Vedi nota in 2020_06_24_121840: il `->change()` di dbal 2.x genera DDL
        // invalido su MySQL 8 (charset `utf8mb3` in posizione errata).
        DB::statement('ALTER TABLE `AuditRisposteTeste` MODIFY `tablet_id` INT NULL');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('AuditRisposteTeste', function (Blueprint $table) {
            $table->dropPrimary();
            $table->dropColumn('conclusioni');
        });
        DB::statement('ALTER TABLE `AuditRisposteTeste` MODIFY `tablet_id` VARCHAR(255) NULL');
    }
}
