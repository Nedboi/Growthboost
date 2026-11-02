<?php

namespace App\Connectors;

use App\Contracts\WebsiteConnectorInterface;
use App\Models\ConnectedWebsite;
use InvalidArgumentException;

class WebsiteConnectorFactory
{
    protected array $connectors = [
        'woocommerce' => WooCommerceConnector::class,
        'wordpress' => WordPressConnector::class,
        'shopify' => ShopifyConnector::class,
        'rest_api' => GenericRestApiConnector::class,
        'nazmart' => NazmartConnector::class,
        'vendora' => VendoraConnector::class,
        'hexacom' => HexacomConnector::class,
    ];

    public function create(ConnectedWebsite $website): WebsiteConnectorInterface
    {
        $connectorType = $website->connector_type;

        if (! isset($this->connectors[$connectorType])) {
            throw new InvalidArgumentException("Unknown connector type: {$connectorType}");
        }

        $connectorClass = $this->connectors[$connectorType];

        return new $connectorClass($website);
    }

    public function register(string $type, string $connectorClass): void
    {
        $this->connectors[$type] = $connectorClass;
    }

    public function getAvailableConnectors(): array
    {
        return array_keys($this->connectors);
    }
}
