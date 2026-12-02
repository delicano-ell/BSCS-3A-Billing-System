<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\Meter;
use App\Models\Premise;
use App\Rules\MeterRules;
use App\Support\InputCleaner;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class MeterService
{
    /**
     * @return list<array{id: int, name: string}>
     */
    public function customerTypeOptions(): array
    {
        return CustomerType::query()
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (CustomerType $customerType): array => [
                'id' => $customerType->id,
                'name' => $customerType->name,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function editData(Meter $meter): array
    {
        $meter->load('premise.customer');

        return [
            'id' => $meter->id,
            'meter_number' => $meter->meter_number,
            'account_number' => $meter->premise->customer->account_number,
            'full_name' => $meter->premise->customer->full_name,
            'phone' => $meter->premise->customer->phone ?? '',
            'email' => $meter->premise->customer->email ?? '',
            'street' => $meter->premise->street,
            'barangay' => $meter->premise->barangay,
            'city' => $meter->premise->city,
            'province' => $meter->premise->province,
        ];
    }

    /**
     * @return array{meter: Meter, meter_number: string, account_number: string}
     */
    public function create(array $data): array
    {
        $data = $this->cleanInput($data, false);
        $validated = Validator::make($data, MeterRules::create(), MeterRules::messages())->validate();

        return $this->createWithRetry($validated);
    }

    /** Retries record creation when a generated number collides. */
    private function createWithRetry(array $validated): array
    {
        $attempts = max(1, (int) config('billing.number_generation_retry_count'));

        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            try {
                return $this->createRecords($validated);
            } catch (QueryException $exception) {
                if (! $this->isGeneratedNumberCollision($exception) || $attempt === $attempts - 1) {
                    throw $exception;
                }
            }
        }

        throw new RuntimeException('Unable to generate a unique customer and meter number.');
    }

    /** Creates the customer, premise, and meter in one transaction. */
    private function createRecords(array $validated): array
    {
        return DB::transaction(function () use ($validated): array {
            $accountNumber = Customer::nextAccountNumber();
            $meterNumber = Meter::nextMeterNumber();
            $customer = $this->createCustomer($validated, $accountNumber);
            $premise = $this->createPremise($customer, $validated);
            $meter = $this->createMeter($premise, $validated, $meterNumber);

            return [
                'meter' => $meter,
                'meter_number' => $meterNumber,
                'account_number' => $accountNumber,
            ];
        });
    }

    /** Creates a customer record. */
    private function createCustomer(array $validated, string $accountNumber): Customer
    {
        return Customer::create([
            'account_number' => $accountNumber,
            'full_name' => $validated['full_name'],
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'customer_type_id' => $validated['customer_type_id'],
        ]);
    }

    /** Creates a premise record for the customer. */
    private function createPremise(Customer $customer, array $validated): Premise
    {
        return $customer->premises()->create([
            'street' => $validated['street'],
            'barangay' => $validated['barangay'],
            'city' => $validated['city'],
            'province' => $validated['province'],
        ]);
    }

    /** Creates a meter record for the premise. */
    private function createMeter(Premise $premise, array $validated, string $meterNumber): Meter
    {
        return $premise->meters()->create([
            'meter_number' => $meterNumber,
            'installed_at' => $validated['installed_at'],
            'is_active' => true,
        ]);
    }

    public function update(Meter $meter, array $data): void
    {
        $data = $this->cleanInput($data, true);
        $validated = Validator::make($data, MeterRules::update($meter), MeterRules::messages())->validate();

        try {
            DB::transaction(function () use ($meter, $validated): void {
                $meter->meter_number = $validated['meter_number'];
                $meter->save();

                $customer = $meter->premise->customer;
                $customer->full_name = $validated['full_name'];
                $customer->phone = $validated['phone'] ?? null;
                $customer->email = $validated['email'] ?? null;
                $customer->save();

                $premise = $meter->premise;
                $premise->street = $validated['street'];
                $premise->barangay = $validated['barangay'];
                $premise->city = $validated['city'];
                $premise->province = $validated['province'];
                $premise->save();
            });
        } catch (QueryException $exception) {
            if ($this->isMeterNumberCollision($exception)) {
                throw ValidationException::withMessages([
                    'meter_number' => [MeterRules::messages()['meter_number.unique']],
                ]);
            }

            throw $exception;
        }
    }

    public function delete(Meter $meter): void
    {
        if ($meter->meterReadings()->exists()) {
            throw ValidationException::withMessages([
                'meter' => 'This meter has readings and cannot be deleted.',
            ]);
        }
    
        $meter->delete();
    }

    private function isGeneratedNumberCollision(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        if (! in_array($exception->getCode(), ['23000', '23505'], true)) {
            return false;
        }

        return str_contains($message, 'customers.account_number')
            || str_contains($message, 'customers_account_number_unique')
            || str_contains($message, 'meters.meter_number')
            || str_contains($message, 'meters_meter_number_unique');
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function cleanInput(array $data, bool $updating): array
    {
        foreach (['full_name', 'street', 'barangay', 'city', 'province'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = InputCleaner::text($data[$field]);
            }
        }

        foreach (['phone', 'email'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $field === 'phone'
                    ? InputCleaner::phone($data[$field])
                    : InputCleaner::email($data[$field]);

                if ($data[$field] === '') {
                    $data[$field] = null;
                }
            }
        }

        if ($updating && array_key_exists('meter_number', $data)) {
            $data['meter_number'] = InputCleaner::code($data['meter_number']);
        }

        if (array_key_exists('installed_at', $data)) {
            $data['installed_at'] = InputCleaner::collapseWhitespace($data['installed_at']);
        }

        return $data;
    }

    private function isMeterNumberCollision(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return in_array($exception->getCode(), ['23000', '23505'], true)
            && (
                str_contains($message, 'meters.meter_number')
                || str_contains($message, 'meters_meter_number_unique')
            );
    }
}
