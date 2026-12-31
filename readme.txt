=== Envelat Gestió ===
Contributors: linuxbcn
Tags: events, people, consent, privacy, venue
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.2.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

People, acceptance records and a personal page for organisations that manage their events with Envelat.

== Description ==

Add-on for Envelat to organise events, from the proposal to the day itself.

* Event files by phases, with decision, tasks and what is still to sort out.
* Room occupancy including setting up and taking down, with clash warnings.
* A phone screen for the event day: timetable, one-tap contacts, counters, checklist, incidents and essential phone numbers. It works with poor coverage.
* A "Room manager" role that only sees its own events, invited by email with a QR code. Passwords are never emailed.
* Suppliers, clients, collaborators and team, with a personal link, an email code, a record of what they accepted and their data rights.

== Personal data ==

The contact details stay on your site, are not public and are deleted 12 months and 1 day after their last project unless the person consents to be contacted again. The texts it ships with are templates: have them reviewed by your legal adviser.

Event files keep the name and contact of whoever proposes an event and are erased one year after it. Team phone numbers are shown to other members on the event day screen, which keeps a copy on each team phone until they log out.

== External services ==

None. The QR code is generated on your site. The "WhatsApp" button on the event day screen opens wa.me only when a team member taps it.

== Credits ==

QR code generator by Kazuhiko Arase, MIT licence (includes/vendor/qrcode.php). "QR Code" is a registered trademark of DENSO WAVE INCORPORATED.

== Installation ==

1. Install and activate Envelat.
2. Upload and activate Envelat Gestió.
3. Fill in the contact email and phone in Events > Settings: they are required to send links.

== Changelog ==

= 1.2.0 =
* A welcome page for Programming.
* The promotion screen shows one card per event.

= 1.1.1 =
* The Programming menu is grouped by areas.

= 1.1.0 =
* Promotion material: tick standard or custom sizes and email the request.
* Organisations with contacts, usual team, tax details and invoices.
* Services told apart as your own or external suppliers, with types and one sheet per supplier.
* Equipment inventory with packs and loans to the team.
* Configurable proposal form, with an express version.
* Proposals are counted as pending, approved and discarded.

= 1.0.0 =
* First version as a separate add-on (previously part of the Envelat 1.1 development branch).
