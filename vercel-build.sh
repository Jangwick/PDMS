#!/bin/bash
# Vercel build script — builds frontend and installs backend dependencies
set -e

echo "=== Building frontend ==="
cd frontend
npm install
npm run build
cd ..

echo "=== Installing backend dependencies ==="
cd backend
composer install --no-dev --optimize-autoloader --no-interaction
cd ..

echo "=== Build complete ==="
