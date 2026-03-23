<?php

namespace App\Http\Controllers\Banking;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    /**
     * Display a listing of invoices.
     */
    public function index()
    {
        return view('invoices.index');
    }

    /**
     * Show the form for creating a new invoice.
     */
    public function create()
    {
        return view('invoices.create');
    }

    /**
     * Store a newly created invoice.
     */
    public function store(Request $request)
    {
        // Invoice creation logic
        return redirect()->route('invoices.index')->with('success', 'Invoice created successfully');
    }

    /**
     * Display the specified invoice.
     */
    public function show($id)
    {
        return view('invoices.show', compact('id'));
    }

    /**
     * Show the form for editing the specified invoice.
     */
    public function edit($id)
    {
        return view('invoices.edit', compact('id'));
    }

    /**
     * Update the specified invoice.
     */
    public function update(Request $request, $id)
    {
        // Invoice update logic
        return redirect()->route('invoices.index')->with('success', 'Invoice updated successfully');
    }

    /**
     * Remove the specified invoice.
     */
    public function destroy($id)
    {
        // Invoice deletion logic
        return redirect()->route('invoices.index')->with('success', 'Invoice deleted successfully');
    }
}
