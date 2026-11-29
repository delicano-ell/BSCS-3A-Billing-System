<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->decimal('amount_tendered', 12, 2)->nullable();
            $table->decimal('change_amount', 12, 2)->default(0);
            $table->renameColumn('received_by', 'received_by_name');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
        });

        $cashMethodId = DB::table('payment_methods')->where('name', 'Cash')->value('id');
        if ($cashMethodId === null) {
            $cashMethodId = DB::table('payment_methods')->insertGetId([
                'name' => 'Cash',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $checkMethodId = DB::table('payment_methods')->where('name', 'Check')->value('id');
        if ($checkMethodId !== null) {
            DB::table('payments')->where('payment_method_id', $checkMethodId)->update([
                'payment_method_id' => $cashMethodId,
            ]);
            DB::table('payment_methods')->where('id', $checkMethodId)->delete();
        }

        DB::table('payments')->orderBy('id')->chunkById(100, function ($payments): void {
            foreach ($payments as $payment) {
                $reference = $payment->reference_no;
                $isDuplicate = $reference !== null
                    && DB::table('payments')->where('reference_no', $reference)->where('id', '<', $payment->id)->exists();

                if ($reference === null || $isDuplicate) {
                    $date = Carbon::parse($payment->paid_at)->format('Ymd');
                    $reference = 'PAY-'.$date.'-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT);
                    $suffix = 1;
                    while (DB::table('payments')->where('reference_no', $reference)->where('id', '!=', $payment->id)->exists()) {
                        $reference = 'PAY-'.$date.'-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT).'-'.$suffix++;
                    }
                }

                $userId = DB::table('users')->where('name', $payment->received_by_name)->value('id');

                DB::table('payments')->where('id', $payment->id)->update([
                    'amount_tendered' => $payment->amount,
                    'change_amount' => 0,
                    'reference_no' => $reference,
                    'received_by' => $userId,
                ]);
            }
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->decimal('amount_tendered', 12, 2)->nullable(false)->change();
            $table->string('reference_no')->nullable(false)->change();
            $table->string('received_by_name')->nullable()->change();
            $table->unique('reference_no');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropUnique(['reference_no']);
            $table->string('reference_no')->nullable()->change();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropForeign(['received_by']);
            $table->dropColumn('received_by');
            $table->renameColumn('received_by_name', 'received_by');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn(['amount_tendered', 'change_amount']);
        });
    }
};
