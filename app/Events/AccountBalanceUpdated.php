<?php

namespace App\Events;

use App\Models\Account;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AccountBalanceUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $account;
    public $oldBalance;
    public $newBalance;
    public $transaction;

    /**
     * Create a new event instance.
     */
    public function __construct(Account $account, float $oldBalance, float $newBalance, $transaction = null)
    {
        $this->account = $account;
        $this->oldBalance = $oldBalance;
        $this->newBalance = $newBalance;
        $this->transaction = $transaction;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('user.' . $this->account->user_id),
            new PrivateChannel('account.' . $this->account->id),
        ];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'account.balance.updated';
    }

    /**
     * Get the data to broadcast.
     */
    public function broadcastWith(): array
    {
        return [
            'account' => [
                'id' => $this->account->id,
                'account_number' => $this->account->account_number,
                'account_name' => $this->account->account_name,
                'balance' => $this->newBalance,
                'available_balance' => $this->account->available_balance,
                'currency' => $this->account->currency,
                'currency_symbol' => $this->account->currency_symbol,
            ],
            'balance_change' => [
                'old_balance' => $this->oldBalance,
                'new_balance' => $this->newBalance,
                'difference' => $this->newBalance - $this->oldBalance,
                'percentage_change' => $this->oldBalance != 0 ? 
                    (($this->newBalance - $this->oldBalance) / $this->oldBalance) * 100 : 0,
            ],
            'transaction' => $this->transaction ? [
                'id' => $this->transaction->id,
                'reference' => $this->transaction->transaction_reference,
                'type' => $this->transaction->type,
                'amount' => $this->transaction->amount,
                'description' => $this->transaction->description,
            ] : null,
            'message' => $this->getBalanceUpdateMessage(),
        ];
    }

    private function getBalanceUpdateMessage(): string
    {
        $difference = $this->newBalance - $this->oldBalance;
        $currency = $this->account->currency_symbol;
        $amount = abs(number_format($difference, 2));

        if ($difference > 0) {
            return "Your account balance increased by {$currency}{$amount}";
        } elseif ($difference < 0) {
            return "Your account balance decreased by {$currency}{$amount}";
        } else {
            return "Your account balance remains unchanged";
        }
    }
}
