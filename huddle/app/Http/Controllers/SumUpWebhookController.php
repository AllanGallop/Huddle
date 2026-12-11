<?php

namespace App\Http\Controllers;

use App\Jobs\ConfirmSumUpCheckout;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SumUpWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $event = $request->input('event_type');
        $id = $request->input('id');

        if (($event === null || $event === 'CHECKOUT_STATUS_CHANGED') && is_string($id) && $id !== '') {
            ConfirmSumUpCheckout::dispatch($id);
        }

        return response()->noContent();
    }
}
