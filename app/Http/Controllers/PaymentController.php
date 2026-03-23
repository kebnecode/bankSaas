<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    /**
     * Process payment.
     */
    public function process(Request $request)
    {
        // Payment processing logic
        return response()->json(['status' => 'success', 'message' => 'Payment processed successfully']);
    }

    /**
     * Show payment status.
     */
    public function status($id)
    {
        return view('payment.status', compact('id'));
    }
}
