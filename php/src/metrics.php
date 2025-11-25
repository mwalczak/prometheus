<?php

require_once __DIR__ . '/vendor/autoload.php';

use Prometheus\CollectorRegistry;
use Prometheus\RenderTextFormat;
use Prometheus\Storage\InMemory;
use Prometheus\Storage\APC;

// Use the same storage adapter as index.php
try {
    $adapter = new APC();
} catch (\Exception $e) {
    $adapter = new InMemory();
}

$registry = new CollectorRegistry($adapter);

$renderer = new RenderTextFormat();
$result = $renderer->render($registry->getMetricFamilySamples());

header('Content-Type: ' . RenderTextFormat::MIME_TYPE);
echo $result;
