#!/bin/bash
# deploy.sh - Deploy HD Radius from GitHub Release ZIP
# Usage: ./deploy.sh [version-tag]  OR  ./deploy.sh latest

set -e

REPO="hadiomidvari2497/radius"
INSTALL_DIR="/var/www/html/radius-panel"
BACKUP_DIR="/var/backups/radius-panel"
TEMP_DIR="/tmp/radius-deploy"

# Colors
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m'

log() { echo -e "${GREEN}[$(date '+%H:%M:%S')] $1${NC}"; }
warn() { echo -e "${YELLOW}[$(date '+%H:%M:%S')] $1${NC}"; }
error() { echo -e "${RED}[$(date '+%H:%M:%S')] $1${NC}"; exit 1; }

# Get version
VERSION="${1:-latest}"
if [ "$VERSION" = "latest" ]; then
    log "Fetching latest release..."
    DOWNLOAD_URL=$(curl -s "https://api.github.com/repos/$REPO/releases/latest" | grep "browser_download_url.*hd-radius-" | cut -d '"' -f 4)
    TAG=$(curl -s "https://api.github.com/repos/$REPO/releases/latest" | grep '"tag_name"' | cut -d '"' -f 4)
else
    log "Fetching release $VERSION..."
    DOWNLOAD_URL=$(curl -s "https://api.github.com/repos/$REPO/releases/tags/$VERSION" | grep "browser_download_url.*hd-radius-" | cut -d '"' -f 4)
    TAG="$VERSION"
fi

if [ -z "$DOWNLOAD_URL" ]; then
    error "Release not found or no asset available for $VERSION"
fi

log "Downloading $TAG from $DOWNLOAD_URL"

# Create temp directory
rm -rf "$TEMP_DIR"
mkdir -p "$TEMP_DIR"
cd "$TEMP_DIR"

# Download ZIP
curl -L -o "hd-radius.zip" "$DOWNLOAD_URL"

# Verify ZIP
if ! unzip -t "hd-radius.zip" > /dev/null 2>&1; then
    error "Downloaded ZIP is corrupted"
fi

# Backup current installation
log "Creating backup..."
mkdir -p "$BACKUP_DIR"
BACKUP_NAME="radius-panel-backup-$(date '+%Y%m%d-%H%M%S').tar.gz"
tar -czf "$BACKUP_DIR/$BACKUP_NAME" -C "$(dirname "$INSTALL_DIR")" "$(basename "$INSTALL_DIR")" 2>/dev/null || true
log "Backup saved to $BACKUP_DIR/$BACKUP_NAME"

# Extract new version
log "Extracting new version..."
rm -rf "$INSTALL_DIR.new"
mkdir -p "$INSTALL_DIR.new"
unzip -q "hd-radius.zip" -d "$INSTALL_DIR.new"

# Preserve config.php and .env if they exist
if [ -f "$INSTALL_DIR/config.php" ]; then
    cp "$INSTALL_DIR/config.php" "$INSTALL_DIR.new/config.php"
    log "Preserved config.php"
fi
if [ -f "$INSTALL_DIR/.env" ]; then
    cp "$INSTALL_DIR/.env" "$INSTALL_DIR.new/.env"
    log "Preserved .env"
fi

# Atomic swap
log "Swapping directories..."
mv "$INSTALL_DIR" "$INSTALL_DIR.old"
mv "$INSTALL_DIR.new" "$INSTALL_DIR"

# Fix permissions
log "Fixing permissions..."
chown -R www-data:www-data "$INSTALL_DIR"
find "$INSTALL_DIR" -type f -name "*.php" -exec chmod 644 {} \;
find "$INSTALL_DIR" -type d -exec chmod 755 {} \;

# Cleanup old
rm -rf "$INSTALL_DIR.old"
rm -rf "$TEMP_DIR"

log "Deployment completed successfully! Version: $TAG"
log "Backup available at: $BACKUP_DIR/$BACKUP_NAME"
warn "Don't forget to run migrations if needed:"
warn "  cd $INSTALL_DIR/database && mysql -u root -p radius_panel < panel_schema.sql"
warn "  (then run any new migration files)"