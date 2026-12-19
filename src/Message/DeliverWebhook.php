<?php

declare(strict_types=1);

namespace App\Message;

use App\Message\Interface\TransactionNotificationInterface;

// One message per subscriber, so a failing app never replays the Discord notification or the other apps
final readonly class DeliverWebhook implements TransactionNotificationInterface
{
    public function __construct(public string $transactionId, public string $subscriber)
    {
    }
}
