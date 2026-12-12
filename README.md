# ISPConfig Prosody · 0.2.0

Single-domain account management for a private XMPP service. Tested on Ubuntu 24.04, Prosody 13.0.8 (epoll), PHP 8.3 and ISPConfig 3.3.3p3. Standalone add-on. No ISPConfig database changes. The stock Metronome module must stay disabled.

The System menu exposes XMPP → Prosody to the primary administrator. Czech and English labels. Create, list, reset passwords, disable, enable and delete. Choose New account or use the actions beside an existing account. Disable first and enter the full JID to delete. Deletion is irreversible without a backup. The domain is fixed at installation. Use lowercase ASCII account names starting with a letter or digit. Choose random 16–128 character printable ASCII passwords without spaces.

## Deployment

Target a fresh, single-host system only. Review scripts and test in staging. Scripts do not install dependencies, configure DNS, request certificates or change firewalls. Back up the ISPConfig interface, packages, APT, systemd, firewall and any existing Prosody data. Do not overwrite an existing deployment. Use a valid automated full-chain certificate for the JID domain. Prefer a dedicated key. Systemd passes the certificate and key to Prosody on startup.

Install ACL utilities, OpenSSL, PHP CLI, Python 3, cron, unattended-upgrades and Prosody 13 from the [upstream repository](https://prosody.im/download/package_repository). Keep Prosody stopped until configured. The panel must run as ispconfig. Run as root inside a trusted copy.

```bash
./install.sh backend chat.example.org /path/fullchain.pem /path/privkey.pem
systemctl start prosody
runuser -u ispconfig -- python3 -S - chat.example.org < smoke.py
runuser -u ispconfig -- bash test-panel.sh
./install.sh panel
./activate.sh
./rollback.sh --check
```

The test-panel script expects the current directory and fixtures readable by ispconfig. Never deploy test fixtures in the web root. Tests create temporary users and delete them on success. Inspect any leftovers after failures. Panel tests simulate the ISPConfig application context. Also verify the actual browser session manually.

Activation binds TCP 5222 on IPv4 and IPv6, enables startup and schedules daily certificate refresh checks. It adds the stable Prosody repository to unattended upgrades on Noble, including regular releases. Verify with unattended-upgrade --dry-run --debug before opening TCP 5222. Monitor new releases, compatibility and certificate dates. The configuration uses service credentials visible inside the systemd service. Standalone prosodyctl certificate checks may not see them. Verify live STARTTLS.

## Trust boundaries

Access to the socket grants control of every account. Restrict processes running as ispconfig and prosody. The socket uses Linux ACLs and a fixed operation set. No network admin API. No plaintext password storage by this plugin. Any server-side password handling depends on secure HTTPS and trusted panel code. Audit proxy and application logging. Use full service restarts to reapply ACLs after changes. Recheck both panel files after ISPConfig upgrades.

No federation, open registration, file upload or message archive module. Offline storage is enabled. PEP supports device metadata. Clients must enforce OMEMO and verify keys. The service does not enforce encrypted message content. No AI or privileged automation included.

## Recovery

Close any added firewall rules. Run ./rollback.sh --check then ./rollback.sh --restore after reviewing changes. This stops Prosody, backs up its data, moves plugin files aside and restores the original Prosody configuration. Packages, repository, data and firewall are managed separately. Never restore an entire system configuration over unrelated newer changes.

## Česká obsluha

V ISPConfig otevřete jako hlavní správce Systém → XMPP → Prosody. Vyberte Nový účet, zadejte jméno bez domény a nové heslo. V klientu zadejte celou adresu. Pro smazání nejprve účet zablokujte a potom potvrďte celou adresu. V klientu zapněte OMEMO a ověřte otisky zařízení.
