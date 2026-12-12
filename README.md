# ISPConfig Prosody · 0.3.1

![Developed with OpenAI Codex](https://img.shields.io/badge/Developed_with-OpenAI_Codex-412991?logo=openai&logoColor=white)

[Český návod](docs/cs.md) · [Installation](docs/install.md) · [Changelog](CHANGELOG.md) · [Security](SECURITY.md) · [MIT License](LICENSE)

**Robert Benedikt** · Independent community project.

![XMPP account management with sample data](docs/accounts.png)

<details><summary>Domain administration with sample data</summary>

![Domain administration](docs/domains.png)

</details>

Single-server ISPConfig add-on for multi-domain XMPP. Tested on Ubuntu 24.04, Prosody 13.0.8 (epoll), PHP 8.3 and ISPConfig 3.3.3p3. Uses native menu hooks, no ISPConfig database migrations. Keep the stock Metronome backend disabled.

## Administration

Open System → XMPP → XMPP domains as the primary administrator. Only domains with local DNS and a verified certificate / key pair can be newly enabled. A website is optional. Domain activation, deactivation and certificate changes briefly restart Prosody. A stopped domain retains its accounts. The primary server domain remains permanently admin-only.

After activation, review the client ID before clicking **Allow client management**. **This delegates all accounts on that domain**, including password resets and permanent deletion. Client access starts disabled. Mail → XMPP → Prosody appears for eligible clients when the Mail menu is reloaded. Each request checks current ISPConfig ownership, active client, mail module, explicit binding and client XMPP limit. Ambiguous owners are excluded. Positive quotas count all accounts on currently delegated active domains, including disabled accounts. Zero denies access, negative means unlimited. Removing a grant blocks future panel operations but does not disconnect XMPP users. Review accounts and disable domains before transferring ownership.

Select an active domain to filter accounts or create a JID. The password generator uses browser Web Crypto over HTTPS, selects a 24-character password and fills both fields. Choose a unique password. Disable before deleting and confirm the full JID.

On the client Limits tab, the primary administrator sees the Prosody host and delegation instructions when the native XMPP selector is empty. Sign out and back in after installing the hook. Only the XMPP account limit applies to Prosody.

## Prerequisites

Single server with ID 1, database dbispconfig, local root mysql socket, ISPConfig user ispconfig, hostname -f matching the primary XMPP host. Requires Python 3 with cryptography, PHP CLI, iproute2, ACL utilities, OpenSSL, systemd, cron and a trusted Prosody 13 install. Review scripts in staging. Do not copy this repository to a document root. Only the files explicitly installed by the scripts belong in ISPConfig. The test scripts use disposable accounts.

## Upgrade from 0.2.0

Run as root from the repository. Keep the backup path printed by backup.sh. For a consistent snapshot schedule a maintenance window and pause writes. Keep an encrypted off-server copy.

```bash
./backup.sh
php -d zend.assertions=1 -d assert.exception=1 permissions-test.php
python3 request-test.py
./isolated.sh
./upgrade.sh prepare
./upgrade.sh backend
./upgrade.sh panel
systemctl status isp-prosody-sync.timer
journalctl -u isp-prosody-sync.service -n 20
```

The backend stage restarts Prosody and tests disposable accounts on the primary domain. The panel test requires a directory readable by ispconfig. Run it in an isolated copy using runuser -u ispconfig -- bash test-panel.sh. The test simulates the ISPConfig application context. Also verify the actual authenticated UI.

For a new deployment follow the [fresh installation guide](docs/install.md) before the upgrade steps.

## DNS and TLS

Every resolved address must be local. No automatic DNS changes, ACME issuance or SRV discovery. The synchronizer checks active web and mail domains and exact certificate filenames under root-managed acme.sh and ISPConfig web SSL directories. For additional domains place a full chain and key named example.org.crt and example.org.key under /etc/isp-prosody-certs. Use root ownership and 0600 for the key. Files and ancestors must be trusted, with no symlinks or group/world write access. Renew certificates at their source. The primary service retains the daily rotation check from 0.2.0.

Every two minutes the timer validates the hostnames, chains and keys. Only selected additional hosts get private key copies under /etc/prosody/isp-managed. A failed rollout attempts to restore the previous version. The UI flags missing certificates and expiry within 21 days. Monitor the systemd journal. No email alerts are configured. Preserve /var/lib/isp-prosody, /etc/prosody and /var/lib/prosody when backing up. Verify the panel files after ISPConfig upgrades.

## Recovery

Run ./downgrade.sh /path/to/backup --check and inspect changes before using --restore. The downgrade stops synchronization, archives the current state and restores the old panel and config. Secondary domains go offline. User stores are retained. The older rollback.sh is solely for removing a single-host installation after downgrade.

## Česky

Hlavní správce vybere Systém → XMPP → Domény XMPP. Po zapnutí domény obnovte seznam za dvě až tři minuty. Ověřte číslo zákazníka a teprve poté použijte **Povolit správu klientem**. Zákazník uvidí účty v E-mail → XMPP → Prosody. Odebrání oprávnění neruší účty. U nové adresy vyberte doménu a zadejte pouze jméno bez zavináče. Uložte si vygenerované heslo před odesláním formuláře.

## Authors & Credits

- **Robert Benedikt** – Project creator, architecture, requirements and maintainer.
- **OpenAI Codex (GPT-6)** – AI-assisted software development, implementation, security review, testing and documentation.

*This project was developed through collaboration between Robert Benedikt and OpenAI Codex.*
