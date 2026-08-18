<?php
/**
 * Vercel serverless function entry point.
 *
 * All /api/* requests are routed here by vercel.json rewrites.
 * This file bootstraps the Laravel application from the backend directory.
 */
require __DIR__ . '/../backend/public/index.php';
