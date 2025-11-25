<?php

require_once __DIR__ . '/vendor/autoload.php';

use Prometheus\CollectorRegistry;
use Prometheus\Storage\InMemory;
use Prometheus\Storage\APC;

// Use APCu for persistent storage across requests
// Falls back to InMemory if APCu is not available
try {
    $adapter = new APC();
} catch (\Exception $e) {
    $adapter = new InMemory();
}

$registry = new CollectorRegistry($adapter);

// Get or create a counter
$counter = $registry->getOrRegisterCounter(
    'app',
    'http_requests_total',
    'Total number of HTTP requests',
    ['method', 'endpoint']
);

// Get or create a histogram for response time
$histogram = $registry->getOrRegisterHistogram(
    'app',
    'http_request_duration_seconds',
    'HTTP request duration in seconds',
    ['method', 'endpoint'],
    [0.01, 0.05, 0.1, 0.5, 1, 2, 5]
);

// Get or create a gauge
$gauge = $registry->getOrRegisterGauge(
    'app',
    'active_users',
    'Number of currently active users'
);

// Simulate request processing
$startTime = microtime(true);

// Increment request counter
$counter->inc(['GET', '/']);

// Simulate some processing time
usleep(rand(10000, 100000)); // 10-100ms

// Set random active users
$gauge->set(rand(10, 100));

// Record response time
$duration = microtime(true) - $startTime;
$histogram->observe($duration, ['GET', '/']);

?>
<!DOCTYPE html>
<html>
<head>
    <title>PHP Prometheus Demo</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
        }
        .card {
            background: #f5f5f5;
            padding: 20px;
            margin: 20px 0;
            border-radius: 8px;
        }
        a {
            color: #0066cc;
        }
        code {
            background: #e0e0e0;
            padding: 2px 6px;
            border-radius: 4px;
        }
    </style>
</head>
<body>
    <h1>PHP Prometheus Demo</h1>

    <div class="card">
        <h2>Metrics Generated</h2>
        <p>Each page load generates the following metrics:</p>
        <ul>
            <li><strong>app_http_requests_total</strong> - Counter incremented on each request</li>
            <li><strong>app_http_request_duration_seconds</strong> - Histogram of request duration</li>
            <li><strong>app_active_users</strong> - Gauge with random active user count</li>
        </ul>
    </div>

    <div class="card">
        <h2>Links</h2>
        <ul>
            <li><a href="/metrics.php">View Raw Metrics</a> - Prometheus scrape endpoint</li>
            <li><a href="http://localhost:9090" target="_blank">Prometheus UI</a> - Query and visualize metrics</li>
        </ul>
    </div>

    <div class="card">
        <h2>Example Prometheus Queries</h2>
        <ul>
            <li><code>app_http_requests_total</code> - Total requests</li>
            <li><code>rate(app_http_requests_total[1m])</code> - Requests per second</li>
            <li><code>app_http_request_duration_seconds_bucket</code> - Duration histogram</li>
            <li><code>app_active_users</code> - Current active users</li>
        </ul>
    </div>

    <div class="card">
        <h2>Request Stats</h2>
        <p>Response time: <?php echo round($duration * 1000, 2); ?>ms</p>
        <p>Refresh this page to generate more metrics!</p>
    </div>
</body>
</html>