# ISPConfig Prosody

Doplněk pro správu Jabber účtů na jednom serveru ISPConfig. Autor Robert Benedikt. Licence MIT.

## Instalace

Na testovacím serveru Ubuntu 24.04 ověřte předpoklady uvedené v [README](../README.md#prerequisites). Vyžaduje se server s ID 1, místní databáze dbispconfig, Prosody 13 a platný certifikát pro jméno serveru. Zálohujte data a konfiguraci. Do ověření instalace ponechte port 5222 z internetu uzavřený.

Pro čistou instalaci použijte [postup s příkazy](install.md). Nejdříve se z Git historie instaluje verze 0.2.0 pro jedinou doménu. Poté přepněte na main a proveďte [aktualizaci](../README.md#upgrade-from-020). Skripty krátce restartují službu. Před otevřením portu ověřte TLS, přihlášení a automatické obnovování certifikátu.

## Správa

V nabídce Systém → XMPP → Domény XMPP vyberte doménu s platným certifikátem a místním DNS. Po zapnutí vyčkejte dvě až tři minuty a obnovte stránku. Před povolením správy ověřte číslo zákazníka. Získá právo změnit heslo i smazat kterýkoli účet na dané doméně.

Zákazník otevře E-mail → XMPP → Prosody. Vybere doménu a zadá jméno bez zavináče. Vygenerované heslo si před uložením zkopíruje do správce hesel. Před smazáním musí účet zablokovat a potvrdit celou adresu.

Při převodu domény odeberte oprávnění a zkontrolujte účty. Vypnutí domény zachová data. Postup návratu popisuje [obnova](../README.md#recovery).
