#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────────────────
# UK Jobs Guide — Production Queue & Scheduler Setup
# Run once after deploying to the server:
#   chmod +x deployment/setup-production.sh
#   sudo bash deployment/setup-production.sh
# ─────────────────────────────────────────────────────────────────────────────
set -e

APP_DIR="/var/www/html/backend"
LOG_DIR="/var/log/ukjobs"
WEB_USER="www-data"

echo "=== UK Jobs Guide — Production Setup ==="
echo ""

# 1. Create log directory
echo "[1/6] Creating log directory..."
mkdir -p "$LOG_DIR"
chown "$WEB_USER:$WEB_USER" "$LOG_DIR"
echo "      ✓ $LOG_DIR"

# 2. Run database migrations
echo "[2/6] Running migrations..."
php "$APP_DIR/artisan" migrate --force
echo "      ✓ Migrations complete"

# 3. Seed professions and job sources (safe to re-run — uses firstOrCreate)
echo "[3/6] Seeding professions and sources..."
php "$APP_DIR/artisan" db:seed --class=RolesAndPermissionsSeeder --force
php "$APP_DIR/artisan" db:seed --class=ProfessionSeeder --force
php "$APP_DIR/artisan" db:seed --class=ComprehensiveJobSourcesSeeder --force
php "$APP_DIR/artisan" db:seed --class=UpdateSourceIntervalsSeeder --force
echo "      ✓ Seeding complete"

# 4. Install Supervisor config
echo "[4/6] Installing Supervisor config..."
cp "$APP_DIR/deployment/supervisor/ukjobs-worker.conf" /etc/supervisor/conf.d/ukjobs-worker.conf
mkdir -p "$LOG_DIR"
supervisorctl reread
supervisorctl update
supervisorctl restart ukjobs:* || supervisorctl start ukjobs:*
echo "      ✓ Workers started"

# 5. Install cron for Laravel scheduler (runs every minute)
echo "[5/6] Installing cron job..."
CRON_CMD="* * * * * $WEB_USER php $APP_DIR/artisan schedule:run >> /var/log/ukjobs/scheduler.log 2>&1"
CRON_FILE="/etc/cron.d/ukjobs-scheduler"

echo "$CRON_CMD" > "$CRON_FILE"
chmod 644 "$CRON_FILE"
echo "      ✓ Cron installed at $CRON_FILE"

# 6. Optimise Laravel for production
echo "[6/6] Optimising Laravel..."
php "$APP_DIR/artisan" config:cache
php "$APP_DIR/artisan" route:cache
php "$APP_DIR/artisan" view:cache
php "$APP_DIR/artisan" event:cache
echo "      ✓ Caches built"

echo ""
echo "=== Setup Complete ==="
echo ""
echo "Queue workers:   sudo supervisorctl status ukjobs:*"
echo "Worker logs:     tail -f $LOG_DIR/import-worker.log"
echo "Scheduler log:   tail -f $LOG_DIR/scheduler.log"
echo ""
echo "To run an immediate full import:"
echo "  php $APP_DIR/artisan jobs:fetch-profession --all --pause=10"
echo "  php $APP_DIR/artisan jobs:classify --only-unclassified"
