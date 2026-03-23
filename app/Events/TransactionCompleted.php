<?php

namespace App\Events;

use App\Models\Transaction;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TransactionCompleted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $transaction;
    public $user;

    /**
     * Create a new event instance.
     */
    public function __construct(Transaction $transaction)
    {
        $this->transaction = $transaction;
        $this->user = $transaction->user;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('user.' . $this->user->id),
            new PrivateChannel('account.' . $this->transaction->from_account_id),
            new PrivateChannel('account.' . $this->transaction->to_account_id),
        ];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'transaction.completed';
    }

    /**
     * Get the data to broadcast.
     */
    public function broadcastWith(): array
    {
        return [
            'transaction' => [
                'id' => $this->transaction->id,
                'reference' => $this->transaction->transaction_reference,
                'type' => $this->transaction->type,
                'amount' => $this->transaction->amount,
                'currency' => $this->transaction->currency,
                'description' => $this->transaction->description,
                'status' => $this->transaction->status,
                'created_at' => $this->transaction->created_at->toISOString(),
                'from_account' => $this->transaction->fromAccount ? [
                    'id' => $this->transaction->fromAccount->id,
                    'account_number' => $this->transaction->fromAccount->account_number,
                    'account_name' => $this->transaction->fromAccount->account_name,
                ] : null,
                'to_account' => $this->transaction->toAccount ? [
                    'id' => $this->transaction->toAccount->id,
                    'account_number' => $this->transaction->toAccount->account_number,
                    'account_name' => $this->transaction->toAccount->account_name,
                ] : null,
            ],
            'message' => $this->getTransactionMessage(),
        ];
    }

    private function getTransactionMessage(): string
    {
        $type = $this->transaction->type;
        $amount = number_format($this->transaction->amount, 2);
        $currency = $this->transaction->currency_symbol;

        switch ($type) {
            case 'transfer':
                return "Transfer of {$currency}{$amount} completed successfully";
            case 'deposit':
                return "Deposit of {$currency}{$amount} received";
            case 'withdrawal':
                return "Withdrawal of {$currency}{$amount} completed";
            case 'payment':
                return "Payment of {$currency}{$amount} processed";
            default:
                return "Transaction of {$currency}{$amount} completed";
        }
    }
}
