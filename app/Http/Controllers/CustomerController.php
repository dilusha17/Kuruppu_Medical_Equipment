<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\Customers;

class CustomerController extends Controller
{
    /**
     * Return all customers with their VAT detail fields merged (LEFT JOIN).
     */
    public function all()
    {
        return response()->json(
            DB::table('customers')
                ->leftJoin('customers_vat_details', 'customers.id', '=', 'customers_vat_details.customer_id')
                ->select(
                    'customers.id',
                    'customers.name',
                    'customers.contact_no',
                    'customers.email',
                    'customers.email_confirmed_at',
                    'customers.address',
                    'customers.is_vat',
                    'customers.balance_amount',
                    'customers_vat_details.company_name',
                    'customers_vat_details.nick_name',
                    'customers_vat_details.company_address',
                    'customers_vat_details.company_contact',
                    'customers_vat_details.vat_number'
                )
                ->orderBy('customers.name')
                ->get()
                ->map(fn($customer) => $this->withEmailState($customer))
        );
    }

    /**
     * Create a new customer.
     * Core fields go to `customers`; VAT details go to `customers_vat_details`.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'            => 'required|string|max:255',
            'contact_no'      => 'required|string',
            'email'           => 'required|email:filter|max:255',
            'email_confirmed' => 'sometimes|boolean',
            'address'         => 'nullable|string',
            'is_vat'          => 'required|boolean',
            'company_name'    => 'nullable|required_if:is_vat,true|string',
            'nick_name'       => 'nullable|string',
            'company_address' => 'nullable|required_if:is_vat,true|string',
            'company_contact' => 'nullable|string',
            'vat_number'      => 'nullable|required_if:is_vat,true|string',
        ]);

        $customer = Customers::create([
            'name'       => $validated['name'],
            'contact_no' => $validated['contact_no'],
            'email'      => $validated['email'],
            'email_confirmed_at' => $this->canConfirmEmails() && $request->boolean('email_confirmed') ? now() : null,
            'address'    => $validated['address'] ?? null,
            'is_vat'     => $validated['is_vat'],
        ]);

        if ($validated['is_vat']) {
            DB::table('customers_vat_details')->insert([
                'customer_id'     => $customer->id,
                'company_name'    => $validated['company_name']    ?? null,
                'nick_name'       => $validated['nick_name']       ?? null,
                'company_address' => $validated['company_address'] ?? null,
                'company_contact' => $validated['company_contact'] ?? null,
                'vat_number'      => $validated['vat_number']      ?? null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        }

        return response()->json($this->findWithVat($customer->id), 201);
    }

    /**
     * Update an existing customer.
     */
    public function update(Request $request, $id)
    {
        $customer = Customers::findOrFail($id);

        $validated = $request->validate([
            'name'            => 'required|string|max:255',
            'contact_no'      => 'required|string',
            'email'           => 'required|email:filter|max:255',
            'email_confirmed' => 'sometimes|boolean',
            'address'         => 'nullable|string',
            'is_vat'          => 'required|boolean',
            'company_name'    => 'nullable|required_if:is_vat,true|string',
            'nick_name'       => 'nullable|string',
            'company_address' => 'nullable|required_if:is_vat,true|string',
            'company_contact' => 'nullable|string',
            'vat_number'      => 'nullable|required_if:is_vat,true|string',
        ]);

        // A changed address is unconfirmed again unless an owner or admin ticks it.
        $confirmedAt = strcasecmp((string) $customer->email, $validated['email']) === 0
            ? $customer->email_confirmed_at
            : null;
        if ($this->canConfirmEmails() && $request->has('email_confirmed')) {
            $confirmedAt = $request->boolean('email_confirmed') ? ($confirmedAt ?? now()) : null;
        }

        $customer->update([
            'name'       => $validated['name'],
            'contact_no' => $validated['contact_no'],
            'email'      => $validated['email'],
            'email_confirmed_at' => $confirmedAt,
            'address'    => $validated['address'] ?? null,
            'is_vat'     => $validated['is_vat'],
        ]);

        if ($validated['is_vat']) {
            DB::table('customers_vat_details')->updateOrInsert(
                ['customer_id' => $id],
                [
                    'company_name'    => $validated['company_name']    ?? null,
                    'nick_name'       => $validated['nick_name']       ?? null,
                    'company_address' => $validated['company_address'] ?? null,
                    'company_contact' => $validated['company_contact'] ?? null,
                    'vat_number'      => $validated['vat_number']      ?? null,
                    'updated_at'      => now(),
                ]
            );
        } else {
            // Customer is no longer VAT — remove any existing VAT detail record
            DB::table('customers_vat_details')->where('customer_id', $id)->delete();
        }

        return response()->json($this->findWithVat($id));
    }

    /**
     * Confirm several stored addresses at once. Malformed ones are left unconfirmed.
     */
    public function confirmEmails(Request $request)
    {
        $validated = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer|exists:customers,id',
        ]);

        $valid = Customers::whereIn('id', $validated['ids'])->whereNull('email_confirmed_at')->get()
            ->filter(fn($customer) => filter_var($customer->email, FILTER_VALIDATE_EMAIL) !== false);

        Customers::whereIn('id', $valid->pluck('id'))->update(['email_confirmed_at' => now()]);

        return response()->json(['confirmed' => $valid->count()]);
    }

    /**
     * Delete a customer (cascade deletes the VAT details row via FK).
     */
    public function delete($id)
    {
        Customers::findOrFail($id)->delete();
        return response()->json(['message' => 'Customer deleted']);
    }

    /**
     * Helper: fetch a single customer row with VAT details merged.
     */
    private function findWithVat($id)
    {
        $customer = DB::table('customers')
            ->leftJoin('customers_vat_details', 'customers.id', '=', 'customers_vat_details.customer_id')
            ->select(
                'customers.id',
                'customers.name',
                'customers.contact_no',
                'customers.email',
                'customers.email_confirmed_at',
                'customers.address',
                'customers.is_vat',
                'customers.balance_amount',
                'customers_vat_details.company_name',
                'customers_vat_details.nick_name',
                'customers_vat_details.company_address',
                'customers_vat_details.company_contact',
                'customers_vat_details.vat_number'
            )
            ->where('customers.id', $id)
            ->first();

        return $this->withEmailState($customer);
    }

    private function withEmailState($customer)
    {
        $customer->email_valid = filter_var($customer->email, FILTER_VALIDATE_EMAIL) !== false;

        return $customer;
    }

    // Confirming an address lets invoice details be emailed to it.
    private function canConfirmEmails(): bool
    {
        return in_array(Auth::user()?->role?->name, ['owner', 'admin'], true);
    }
}

