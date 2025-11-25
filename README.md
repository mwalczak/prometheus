# PHP Prometheus Metrics - Label Migration Testing

This project demonstrates how to work with Prometheus metrics in PHP and test different label migration strategies.

## Quick Start

```bash
# Start the stack (composer install runs automatically on first start)
docker-compose up --build -d

# Verify it's running
curl http://localhost:8080
```

> **Note:** The container automatically runs `composer install` on startup if the `vendor` directory is missing. The vendor folder is synced to your host via volume mount, so IDE autocompletion works.

## URLs

| Service | URL | Description |
|---------|-----|-------------|
| PHP App | http://localhost:8080 | Demo application |
| Metrics | http://localhost:8080/metrics.php | Prometheus scrape endpoint |
| Prometheus | http://localhost:9090 | Prometheus UI |
| Migration Tests | http://localhost:8080/migration_test.php | Label migration scenarios |

## Project Structure

```
.
├── docker-compose.yml
├── README.md
├── php/
│   ├── Dockerfile              # Auto-installs composer deps on startup
│   └── src/
│       ├── composer.json
│       ├── vendor/             # Auto-created, IDE autocompletion works
│       ├── index.php           # Demo app with metrics
│       ├── metrics.php         # Prometheus scrape endpoint
│       ├── test_labels.php     # Label mismatch tests
│       └── migration_test.php  # Migration scenario tests
└── prometheus/
    └── prometheus.yml          # Prometheus config
```

## Metrics Generated

The demo app (`index.php`) generates these metrics on each page load:

| Metric | Type | Labels | Description |
|--------|------|--------|-------------|
| `app_http_requests_total` | Counter | method, endpoint | Total HTTP requests |
| `app_http_request_duration_seconds` | Histogram | method, endpoint | Request duration |
| `app_active_users` | Gauge | - | Simulated active users |

## Label Migration Testing

### The Problem

You have an existing counter in production:
```
app_orders_total{kind="online", store="store_1"} 42
```

You want to add a `platform_brand` label for multi-brand support. **What happens?**

### Test Scenarios

#### Reset Storage
```bash
curl "http://localhost:8080/migration_test.php?scenario=reset"
```

#### 1. Simulate Legacy System (Current Production)
```bash
curl "http://localhost:8080/migration_test.php?scenario=legacy"
```
Creates metrics with 2 labels: `kind`, `store`

#### 2. Option 1: Add Label to Existing Metric (BAD)
```bash
curl "http://localhost:8080/migration_test.php?scenario=option1_bad"
```
**Result:** Corrupts storage! The metrics endpoint will error.

#### 3. Option 2: New Metric Name (GOOD)
```bash
curl "http://localhost:8080/migration_test.php?scenario=option2_new_metric"
```
Creates a new metric `app_orders_by_brand_total` alongside the legacy one.

#### 4. Option 3: Default Value for New Label (RECOMMENDED)
```bash
curl "http://localhost:8080/migration_test.php?scenario=option3_default_value"
```
All metrics use 3 labels, with `platform_brand="default"` for non-branded requests.

#### 5. Option 4: Recording Rules
```bash
curl "http://localhost:8080/migration_test.php?scenario=option4_recording_rules"
```
Shows how to use Prometheus recording rules for backward-compatible aggregations.

### View Results
```bash
# Check metrics output
curl http://localhost:8080/metrics.php

# Or in Prometheus UI
open http://localhost:9090
```

## Recommended Migration Strategy

### Step 1: Create New Metric with Default Value

```php
$counter = $registry->getOrRegisterCounter(
    'app',
    'orders_v2_total',  // New metric name
    'Total orders processed',
    ['kind', 'store', 'platform_brand']  // All 3 labels
);

// Legacy code paths (no brand context)
$counter->inc(['online', 'store_1', 'default']);

// New multi-brand code
$counter->inc(['online', 'store_1', 'brand_a']);
$counter->inc(['online', 'store_1', 'brand_b']);
```

### Step 2: Prometheus Queries

```promql
# Total orders (like old metric)
sum by (kind, store) (app_orders_v2_total)

# Orders by brand
sum by (platform_brand) (app_orders_v2_total)

# Only branded orders (exclude legacy)
app_orders_v2_total{platform_brand!="default"}

# Specific brand
app_orders_v2_total{platform_brand="brand_a"}
```

### Step 3: Optional Recording Rules

Add to `prometheus/prometheus.yml`:

```yaml
rule_files:
  - /etc/prometheus/rules.yml
```

Create `prometheus/rules.yml`:

```yaml
groups:
  - name: orders_aggregations
    rules:
      # Backward-compatible aggregation (like old 2-label metric)
      - record: app:orders_total:sum
        expr: sum by (kind, store) (app_orders_v2_total)

      # Per-brand totals
      - record: app:orders_by_brand:sum
        expr: sum by (platform_brand) (app_orders_v2_total)
```

### Step 4: Migration Checklist

- [ ] Deploy new metric alongside old one
- [ ] Update application code to write to both metrics
- [ ] Verify new metric appears in Prometheus
- [ ] Update Grafana dashboards to use new metric
- [ ] Update alerting rules to use new metric
- [ ] Monitor for any issues
- [ ] Remove old metric from application code
- [ ] (Optional) Keep old metric for historical queries

## Common Issues

### "array_combine(): Argument #1 and #2 must have same number of elements"

**Cause:** You tried to register the same metric name with different labels.

**Fix:** Reset storage and use a new metric name:
```bash
curl "http://localhost:8080/migration_test.php?scenario=reset"
```

### "Labels are not defined correctly"

**Cause:** Calling `inc()` with wrong number of label values.

**Fix:** Ensure label values match label definition:
```php
// Definition has 3 labels
$counter = $registry->getOrRegisterCounter('app', 'test', 'desc', ['a', 'b', 'c']);

// Must provide exactly 3 values
$counter->inc(['val_a', 'val_b', 'val_c']);  // ✓ Correct
$counter->inc(['val_a', 'val_b']);           // ✗ Error
```

## Stopping the Stack

```bash
docker-compose down

# Remove volumes too
docker-compose down -v
```

## Development

Changes to PHP files in `php/src/` are immediately reflected (volume mounted).

To add new dependencies:
```bash
docker-compose exec php composer require package/name
```

To manually run composer install:
```bash
docker-compose exec php composer install
```
