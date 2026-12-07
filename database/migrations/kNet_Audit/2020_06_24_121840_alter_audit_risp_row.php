<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AlterAuditRispRow extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('AuditRisposteRighe', function (Blueprint $table) {
            $table->dropColumn('id');
        });
        Schema::table('AuditRisposteRighe', function (Blueprint $table) {
            $table->integer('id')->unsigned()->autoIncrement();
            $table->integer('voto');
        });
        // `->change()` usa doctrine/dbal 2.x, che su MySQL 8 genera DDL invalido
        // (`... INT CHARACTER SET utf8mb3 NOT NULL COLLATE ...`: le clausole sono
        // in ordine sbagliato e il charset `utf8` ora si chiama `utf8mb3`).
        // DDL esplicito: stesso risultato, compatibile con MySQL 5.7 e 8.x.
        DB::statement('ALTER TABLE `AuditRisposteRighe` MODIFY `tablet_id` INT NULL');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('AuditRisposteRighe', function (Blueprint $table) {
            $table->dropPrimary();
            $table->dropColumn('voto');
        });
        DB::statement('ALTER TABLE `AuditRisposteRighe` MODIFY `tablet_id` VARCHAR(255) NULL');
    }
}
