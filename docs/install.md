# Fresh installation on Ubuntu 24.04

Check the [prerequisites](../README.md#prerequisites). Use a dedicated test host first. Back up ISPConfig, the package list, /etc and server data. Keep TCP 5222 closed externally during setup. This procedure assumes a single ISPConfig server and an unused Prosody installation. Do not use it to replace a working XMPP service.

1. Install Prosody 13 from the [official packages](https://prosody.im/download/package_repository), Python 3 with cryptography, ACL utilities, iproute2, PHP CLI, OpenSSL, cron and unattended-upgrades. Stop Prosody. Provide an automatically renewed full chain and matching private key for the server FQDN.
2. Run the following as root from a reviewed checkout outside the web root. Replace the two certificate paths. Use the v0.2.0 bootstrap so the pre-upgrade backup contains the single-domain panel.

```bash
set -eu
git checkout v0.2.0
./install.sh backend "$(hostname -f)" /path/fullchain.pem /path/privkey.pem
systemctl start prosody
runuser -u ispconfig -- python3 -S - "$(hostname -f)" < smoke.py
./install.sh panel
./activate.sh
git checkout main
```

3. Activation binds all interfaces and adds the upstream Prosody repository to unattended upgrades. Check the firewall and review unattended-upgrade --dry-run. Follow the [0.2.0 upgrade steps](../README.md#upgrade-from-020) on main. The scripts restart Prosody and create temporary test accounts.
4. Verify the panel, timer, service journal and TLS before allowing inbound TCP 5222. Test an actual sign-in and revoke a disposable client grant. No federation or public registration is required. Review DNS, renewal and restore procedures before production use.

This procedure uses the Git history. A source ZIP alone does not include the earlier tag.
