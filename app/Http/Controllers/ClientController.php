<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\Request;

class ClientController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name'    => 'required|string|max:255',
            'vat_tin' => 'nullable|string|max:50',
            'phone'   => 'nullable|string|max:50',
            'email'   => 'nullable|email|max:255',
            'address' => 'nullable|string|max:500',
        ]);

        Client::create($data);

        return redirect()->route('dashboard')->with('success', "បានបន្ថែមអតិថិជន «{$data['name']}» ដោយជោគជ័យ!");
    }

    public function destroy(Client $client)
    {
        if ($client->invoices()->exists()) {
            return redirect()->back()->withErrors(['client' => 'មិនអាចលុបអតិថិជនដែលមានវិក្កយបត្របានទេ។']);
        }

        $client->delete();

        return redirect()->back()->with('success', 'បានលុបអតិថិជន។');
    }
}
