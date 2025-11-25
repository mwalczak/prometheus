<?php

require_once __DIR__ . '/vendor/autoload.php';

use Prometheus\CollectorRegistry;
use Prometheus\Storage\APC;
use Prometheus\Storage\InMemory;

header('Content-Type: text/plain');

try {
    $adapter = new APC();
} catch (\Exception $e) {
    $adapter = new InMemory();
}

$registry = new CollectorRegistry($adapter);

$scenario = $_GET['scenario'] ?? 'info';

echo "=== MULTI-BRAND MIGRATION SCENARIOS ===\n\n";

try {
    switch ($scenario) {
        case 'reset':
            $adapter->wipeStorage();
            echo "Storage cleared!\n";
            break;

        case 'legacy':
            // Simulate your current production: counter with 2 labels
            echo "LEGACY SYSTEM: Counter with 2 labels (kind, store)\n";
            echo "This is what you have in production now.\n\n";

            $counter = $registry->getOrRegisterCounter(
                'app',
                'orders_total',
                'Total orders processed',
                ['kind', 'store']
            );

            $counter->inc(['online', 'store_1']);
            $counter->inc(['online', 'store_2']);
            $counter->inc(['pickup', 'store_1']);

            echo "Created metrics:\n";
            echo "  app_orders_total{kind=\"online\",store=\"store_1\"}\n";
            echo "  app_orders_total{kind=\"online\",store=\"store_2\"}\n";
            echo "  app_orders_total{kind=\"pickup\",store=\"store_1\"}\n";
            break;

        case 'option1_bad':
            // BAD: Try to add label to existing metric
            echo "OPTION 1 (BAD): Add 3rd label to existing metric\n";
            echo "Attempting to register same metric with 3 labels...\n\n";

            $counter = $registry->getOrRegisterCounter(
                'app',
                'orders_total',
                'Total orders processed',
                ['kind', 'store', 'platform_brand']  // Added 3rd label!
            );

            $counter->inc(['online', 'store_1', 'brand_a']);

            echo "This will CORRUPT your metrics!\n";
            echo "Check /metrics.php - it will likely error.\n";
            break;

        case 'option2_new_metric':
            // GOOD: Create a new metric name for the new version
            echo "OPTION 2 (RECOMMENDED): New metric name with all labels\n\n";

            // Keep old metric working (for backward compatibility)
            $legacyCounter = $registry->getOrRegisterCounter(
                'app',
                'orders_total',
                'Total orders processed (legacy)',
                ['kind', 'store']
            );
            $legacyCounter->inc(['online', 'store_1']);

            // New metric with brand label
            $newCounter = $registry->getOrRegisterCounter(
                'app',
                'orders_by_brand_total',  // New name!
                'Total orders processed by brand',
                ['kind', 'store', 'platform_brand']
            );

            $newCounter->inc(['online', 'store_1', 'brand_a']);
            $newCounter->inc(['online', 'store_1', 'brand_b']);
            $newCounter->inc(['pickup', 'store_2', 'brand_a']);

            echo "Created TWO metrics:\n";
            echo "1. app_orders_total (legacy, 2 labels) - keeps working\n";
            echo "2. app_orders_by_brand_total (new, 3 labels)\n\n";
            echo "Migration path:\n";
            echo "- Deploy new code that writes to BOTH metrics\n";
            echo "- Update dashboards/alerts to use new metric\n";
            echo "- Eventually deprecate old metric\n";
            break;

        case 'option3_default_value':
            // GOOD: Always use 3 labels, with default value for brand
            echo "OPTION 3 (ALSO GOOD): Always use 3 labels with default value\n\n";

            // First, wipe and start fresh with consistent labels
            $adapter->wipeStorage();

            $counter = $registry->getOrRegisterCounter(
                'app',
                'orders_v2_total',
                'Total orders processed v2',
                ['kind', 'store', 'platform_brand']
            );

            // Old code paths use default brand
            $counter->inc(['online', 'store_1', 'default']);
            $counter->inc(['pickup', 'store_1', 'default']);

            // New multi-brand code uses actual brand
            $counter->inc(['online', 'store_1', 'brand_a']);
            $counter->inc(['online', 'store_1', 'brand_b']);
            $counter->inc(['online', 'store_2', 'brand_a']);

            echo "All metrics have consistent 3 labels:\n";
            echo "  {kind, store, platform_brand}\n\n";
            echo "Prometheus queries:\n";
            echo "  sum(app_orders_v2_total)                           # All orders\n";
            echo "  sum by (platform_brand)(app_orders_v2_total)       # By brand\n";
            echo "  app_orders_v2_total{platform_brand!=\"default\"}     # Only branded\n";
            break;

        case 'option4_recording_rules':
            echo "OPTION 4: Use Prometheus recording rules for aggregation\n\n";

            $counter = $registry->getOrRegisterCounter(
                'app',
                'orders_detailed_total',
                'Detailed orders counter',
                ['kind', 'store', 'platform_brand']
            );

            $counter->inc(['online', 'store_1', 'brand_a']);
            $counter->inc(['online', 'store_1', 'brand_b']);

            echo "In prometheus.yml, add recording rules:\n\n";
            echo "groups:\n";
            echo "  - name: orders_aggregations\n";
            echo "    rules:\n";
            echo "      # Aggregate across brands (like your old metric)\n";
            echo "      - record: app:orders_total:sum\n";
            echo "        expr: sum by (kind, store) (app_orders_detailed_total)\n";
            echo "\n";
            echo "      # Per-brand totals\n";
            echo "      - record: app:orders_by_brand:sum\n";
            echo "        expr: sum by (platform_brand) (app_orders_detailed_total)\n\n";
            echo "Benefits:\n";
            echo "- Raw data has all dimensions\n";
            echo "- Pre-computed aggregations for fast queries\n";
            echo "- Can create backward-compatible views\n";
            break;

        default:
            echo "Available scenarios:\n\n";
            echo "?scenario=reset              - Clear all metrics\n";
            echo "?scenario=legacy             - Simulate current prod (2 labels)\n";
            echo "?scenario=option1_bad        - BAD: Add label to existing metric\n";
            echo "?scenario=option2_new_metric - GOOD: Create new metric name\n";
            echo "?scenario=option3_default_value - GOOD: Use default value for brand\n";
            echo "?scenario=option4_recording_rules - Prometheus recording rules\n";
            echo "\n/metrics.php - View current metrics\n";
    }

} catch (\Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

echo "\n\n=== RECOMMENDATION FOR YOUR CASE ===\n";
echo "Current: app_X_total{kind, store}\n";
echo "Wanted:  app_X_total{kind, store, platform_brand}\n\n";
echo "Best approach: OPTION 3 (default value)\n";
echo "1. Create new metric: app_X_v2_total{kind, store, platform_brand}\n";
echo "2. For non-branded requests, use platform_brand=\"default\"\n";
echo "3. For branded requests, use actual brand\n";
echo "4. Migrate dashboards/alerts to new metric\n";
echo "5. Keep old metric during transition period\n";
