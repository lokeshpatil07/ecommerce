<?php

namespace App\Services\Shipping;

use App\Models\Order;

interface ShippingProviderInterface
{
    /**
     * Check courier serviceability and estimated delivery for a pincode.
     *
     * @param string $deliveryPincode 6-digit Indian pincode
     * @param float|null $weight Package weight in kg (defaults to jewellery standard 0.2kg)
     * @param bool $isCod Whether cash-on-delivery service is requested
     * @return array Serviceability details and available couriers
     */
    public function checkServiceability(string $deliveryPincode, ?float $weight = null, bool $isCod = false): array;

    /**
     * Create an ad-hoc order and shipment on Shiprocket for the given Order.
     *
     * @param Order $order
     * @param string|null $pickupLocation Custom pickup location name configured in Shiprocket
     * @return array Created shipment details including shiprocket_order_id & shipment_id
     */
    public function createOrder(Order $order, ?string $pickupLocation = null): array;

    /**
     * Assign courier partner and generate Air Waybill (AWB) number.
     *
     * @param Order $order
     * @param int|null $courierId Specific courier company ID (e.g. Delhivery, Bluedart), or null for recommended
     * @param int|null $shipmentIdOverride Optional explicit shipment ID override
     * @return array AWB assignment details (awb_code, courier_name, etd)
     */
    public function generateAwb(Order $order, ?int $courierId = null, ?int $shipmentIdOverride = null): array;

    /**
     * Schedule courier pickup from warehouse.
     *
     * @param Order $order
     * @param int|null $shipmentIdOverride Optional explicit shipment ID override
     * @return array Pickup confirmation
     */
    public function requestPickup(Order $order, ?int $shipmentIdOverride = null): array;

    /**
     * Generate downloadable shipping label PDF.
     *
     * @param Order $order
     * @param int|null $shipmentIdOverride Optional explicit shipment ID override
     * @return array Label URL and details
     */
    public function generateLabel(Order $order, ?int $shipmentIdOverride = null): array;

    /**
     * Generate downloadable shipping manifest PDF.
     *
     * @param Order $order
     * @param int|null $shipmentIdOverride Optional explicit shipment ID override
     * @return array Manifest URL and details
     */
    public function generateManifest(Order $order, ?int $shipmentIdOverride = null): array;

    /**
     * Track an active shipment by AWB or shipment ID.
     *
     * @param string $awbCode
     * @return array Live tracking status and chronological scan activities
     */
    public function track(string $awbCode): array;

    /**
     * Cancel an active shipment on Shiprocket.
     *
     * @param Order $order
     * @return array Cancellation result
     */
    public function cancelShipment(Order $order): array;

    /**
     * Process incoming tracking webhook event from Shiprocket.
     *
     * @param array $payload Webhook payload from Shiprocket
     * @return array Handled status details
     */
    public function handleWebhook(array $payload): array;
}
