<?php

namespace App\Actions\Orders;

use App\Enums\AgreementKind;
use App\Enums\AgreementStatus;
use App\Enums\HoldReason;
use App\Models\Agreement;
use App\Models\Order;
use App\Services\Orders\Exceptions\OrderActionException;
use App\Services\Orders\OrderHolds;

/**
 * Put an order under an active framework agreement of the same customer (Spec 06 BR-AG.3): the
 * agreement requirement is then satisfied and the `agreement_unsigned` hold cleared. Passing null
 * unlinks it. New B2B orders (manual and from an offer) are linked automatically to the customer's
 * active framework agreement before their holds are evaluated (Spec 06 section 31.2).
 */
class LinkFrameworkAgreement
{
    public function __construct(protected OrderHolds $holds) {}

    /** The customer's newest active framework agreement, used automatically for a new B2B order. */
    public static function activeFrameworkIdFor(int $customerId): ?int
    {
        $id = Agreement::query()->where('customer_id', $customerId)->where('kind', AgreementKind::Framework)
            ->where('status', AgreementStatus::Active)->orderByDesc('id')->value('id');

        return $id !== null ? (int) $id : null;
    }

    public function handle(Order $order, ?Agreement $agreement): Order
    {
        $order = $order->fresh();

        if ($order->status->isFinal()) {
            throw new OrderActionException('order_final');
        }

        if ($agreement !== null && ($agreement->kind !== AgreementKind::Framework || $agreement->status !== AgreementStatus::Active || $agreement->customer_id !== $order->customer_id)) {
            throw new OrderActionException('framework_invalid');
        }

        $order->framework_agreement_id = $agreement?->id;

        if ($order->hasBindingAgreement()) {
            $this->holds->clear($order, HoldReason::AgreementUnsigned);
        }

        $order->save();

        return $order;
    }
}
