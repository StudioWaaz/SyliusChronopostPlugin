<?php

declare(strict_types=1);

namespace Waaz\SyliusChronopostPlugin\Api;

interface ShippingLabelFetcherInterface
{
    /**
     * Creates the shipment at Chronopost and returns its label.
     *
     * @return array{parcelNumber: string, label: string}|null null when Chronopost returned no label
     */
    public function fetchLabel($shippingGateway, $shipment, float $weight): ?array;
}
