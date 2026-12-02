<?php

declare(strict_types=1);

namespace Modules\Core\Listeners;

use Modules\Core\Events\PaymentRecorded;
use Modules\Core\Models\MembershipCardOrder;
use Modules\Core\Services\MembershipCardCheckout;

class FulfillMembershipCardOrder
{
    public function __construct(private readonly MembershipCardCheckout $checkout)
    {
    }

    public function handle(PaymentRecorded $event): void
    {
        if ($event->payment->payable_type !== MembershipCardOrder::class) {
            return;
        }

        $order = MembershipCardOrder::query()->find($event->payment->payable_id);
        if ($order) {
            $this->checkout->fulfill($order);
        }
    }
}
