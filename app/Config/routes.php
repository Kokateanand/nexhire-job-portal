<?php
/**
 * NexHire - Route Aggregator
 * Aggregates modular domain routes while preserving 100% backward compatibility
 * @var Router $router (injected from App)
 */

$router = $router ?? (isset($this) ? $this->getRouter() : $GLOBALS['app']->getRouter());

require_once __DIR__ . '/routes/public.php';
require_once __DIR__ . '/routes/auth.php';
require_once __DIR__ . '/routes/seeker.php';
require_once __DIR__ . '/routes/recruiter.php';
require_once __DIR__ . '/routes/admin.php';
require_once __DIR__ . '/routes/api.php';
