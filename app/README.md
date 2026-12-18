# The Voice of MSHTS — Setup Guide

This is the shared, online version of your association's dues app: one central database that every admin logs into from anywhere.

## What you need first

A web hosting plan with cPanel, PHP, and MySQL (any of the budget hosts — Namecheap, GreenGeeks, Hostinger, InMotion, Bluehost — work fine for an app this size).

## Step 1 — Create the database

1. In cPanel, open **MySQL Databases**.
2. Create a new database, e.g. `voice_of_mshts`.
3. Create a database user with a password, and add that user to the database with **All Privileges**.
4. Write down the database name, username, and password — you'll need them in Step 3.

## Step 2 — Import the tables

1. In cPanel, open **phpMyAdmin**.
2. Select the database you just created.
3. Click **Import**, choose the file `setup.sql` from this folder, and run it. This creates the `members`, `payments`, and `admin_users` tables, and adds the one admin account (Elijah Ayine-lebna).

## Step 3 — Upload the app files

1. In cPanel, open **File Manager**, go into `public_html` (or a subfolder if you want it at a sub-address).
2. Upload every file and folder from this package (`index.php`, `login.php`, `includes/`, `css/`, etc.) — keep the folder structure exactly as it is.
3. Open `includes/db.php` and edit the four values at the top with the database name, username, and password from Step 1.

## Step 4 — First login

1. Visit your site's address in a browser (e.g. `https://yourdomain.com`).
2. Click **Admin Sign In**.
3. The first time, it will ask you to create a password — after that, use the same password to log in going forward.

## Day to day

- **Members** — add every old student once, with their contact details. A name can only be registered once; repeating a name (in any capital letters or spacing) is refused with a message.
- **Dues Ledger** — covers 2023 to 2050. Click a month next to a member's name to mark it paid; click again to undo. The amount is set by year: GH₵5 a month for 2023–2025 and GH₵10 a month from 2026 onward.
- **Inactive Members** — suggests members who may have left the group, lists those you have marked inactive (with the arrears they still owe), and keeps a follow-up list of active members who haven't paid lately, with phone numbers you can tap to call. See [Members who leave the group](#members-who-leave-the-group).
- **Expenses** — record each amount the association spends: date, category, amount and what it was spent on. You can edit or delete entries, filter by year, and see where the money went by category. The Actual Balance is dues collected minus expenses, shown on the Dashboard and the Expenses page (it turns red if spending is more than the dues collected).
- **Dashboard** — shows totals, who's paid this month, who hasn't, total expenses, the actual balance, and how many members are inactive.
- **Settings** — change the admin password, or download a JSON backup of every member and payment record.

## Members who leave the group

The Inactive Members page keeps the member list honest without losing any money records.

**Suggested: may have left** — members who paid before and then went 6 (or 3, 9, 12: you choose) finished months in a row without paying. The app only suggests. Nothing changes until you confirm.

To avoid false alarms it skips: members who never paid, records added in the last 30 days, the current unfinished month, anyone already inactive, and anyone you press **Keep active** on (that restarts their clock).

**Mark inactive** (from that list, or **Details** on the Members page): dues stop after the month you choose (this month by default). Nothing is deleted. Payments stay, and unpaid months up to that date stay on record as arrears on the member's page and on the Dashboard.

On the ledger, months after that show as “–” (not charged), the member no longer appears in “yet to pay this month”, and dues cannot be recorded for a month they are not charged for.

**Reactivate** any time and choose the month dues resume (the months in between are not charged). Choosing the first not-charged month undoes the marking completely.

**Dues start** — each member has a first month they owe dues (January 2023 unless you set a later month), so people who joined later are not charged for months before they joined. Set it when you add the member, or later on their Details page.

**Remove** on the Members page now asks for confirmation and deletes the member and all their payments for good. Use it for mistakes only; use **Mark inactive** for people who have left.

## Password security

Passwords are never stored. The app uses bcrypt (cost 12): a unique random salt is added to every password and only the salted hash is saved, so even two identical passwords look different in the database. Nobody, including whoever hosts the site, can read the password back. If it is forgotten, open phpMyAdmin > `admin_users`, set the `password` field to NULL, and the app will ask for a new one at the next sign-in.

## Already installed an earlier version?

Upload the new files over the old ones. You can keep your edited `includes/db.php`. The first time the app runs it adds the new database parts it needs (the expenses table, dues start dates and the inactive history) by itself, and existing members start owing dues from January 2023.

Then run the steps in `upgrade.sql` once in phpMyAdmin (**SQL** tab): it checks for repeated names, adds the no-duplicate-names rule, and corrects the stored payment amounts to the GH₵5 / GH₵10 rates. New installs don't need it.

After upgrading, open **Members > Details** for anyone who joined after January 2023 and set their dues start month, otherwise they will show arrears for months before they joined.

## Sharing access with others

Right now there is one shared admin login. If you'd like more than one person to have their own separate login (instead of everyone sharing one password), let me know and I can add that.

## Project team

| Name | GitHub | Role |
|---|---|---|
| Osei-wusu Jepther | @oseiwusujepther-1 | Project manager |
| Peprah Aikins | @peprahaikins01 | Lead developer |
| Hilda Kwakye | @hildakwakye | Tester |
| Derrick Frimpong | @DerrickFrimpong361 | Documentation lead |
