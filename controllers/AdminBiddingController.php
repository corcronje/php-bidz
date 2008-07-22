<?php

class AdminBiddingController
{
    private $bidding;

    public function __construct($bidding) { $this->bidding = $bidding; }

    public function withdraw($method, $input, $adminId)
    {
        if ($method !== 'POST' || !Csrf::validate(auction_input($input, 'csrf_token'))) {
            throw new InvalidArgumentException('Invalid request or security token.');
        }
        $itemId = auction_input($input, 'item_id');
        if (!AuctionWorkflow::positiveId($itemId)) {
            throw new InvalidArgumentException('Invalid item.');
        }
        if (auction_input($input, 'action') !== 'withdraw') {
            throw new InvalidArgumentException('Invalid action.');
        }
        $this->bidding->withdraw($itemId, $adminId);
    }

    public function markUnsold($method, $input, $adminId)
    {
        if ($method !== 'POST' || !Csrf::validate(auction_input($input, 'csrf_token'))) {
            throw new InvalidArgumentException('Invalid request or security token.');
        }
        $itemId = auction_input($input, 'item_id');
        if (!AuctionWorkflow::positiveId($itemId)) {
            throw new InvalidArgumentException('Invalid item.');
        }
        if (auction_input($input, 'action') !== 'mark_unsold') {
            throw new InvalidArgumentException('Invalid action.');
        }
        $this->bidding->markUnsold($itemId, $adminId);
    }
}
