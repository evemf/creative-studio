#!/usr/bin/env bash
# Install locally after reviewing the updater. No secrets, GPU jobs or provider calls.
set -euo pipefail
cd "$(dirname "$0")"
install -d -m 0755 /usr/local/lib/eveliax-service-updater
install -m 0755 service-updater.py /usr/local/lib/eveliax-service-updater/service-updater.py
install -m 0644 eveliax-service-updater.service /etc/systemd/system/
install -m 0644 eveliax-service-updater.timer /etc/systemd/system/
systemctl daemon-reload
echo "Initial inventory (no service replacement):"
python3 /usr/local/lib/eveliax-service-updater/service-updater.py || echo "Inventory reported unavailable services; inspect status.json."
systemctl enable --now eveliax-service-updater.timer
echo "Daily update timer enabled."
