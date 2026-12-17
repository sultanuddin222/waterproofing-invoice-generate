# Waterproofing Quotation & Invoice Maker

A small PHP web app for making quotations, bills and invoices on your company letterheads, saving them as PDF and sending them on WhatsApp. Works on phone and computer.

## What it does

- **Letterheads**: Paragon, Techno, Shaheen (2 versions), Instant and United are already set up. Add more any time by uploading a blank letterhead page image (JPG/PNG), with optional signature/stamp and bank details.
- **Services**: roof waterproofing, roof + heat proofing, Everseal, bitumen membrane, heat proofing, bathroom (2 kinds), water tank, wall, basement, expansion joints, termite proofing, floor mason work, epoxy flooring and materials supply. Picking a service fills in the title, rate, table headings and the step list, payment schedule and warranty. Everything stays editable per client, and you can edit or add services.
- **PDF** in the same layout as your Word quotations: To / Dated block, centred title, S.No / Work Description / Rate / Area / Amount table, total, steps, payment schedule, warranty and signer.
- **WhatsApp**: on your phone, "Send PDF on WhatsApp" opens the share menu with the PDF attached; pick WhatsApp and the contact. "Send link" opens the client's chat directly with a message and a private link to the PDF.
- **History**: search by client, phone, title or number; filter by type, status and letterhead; edit, duplicate, delete (with restore), and turn a quotation into a Bill in one tap.
- Extras: status tracking (Draft, Sent, Approved, Paid), discount and tax, amount in words (lakh/crore), remembers past clients' address and phone, monthly totals, CSV export and JSON backup, password login, installable on the phone home screen.

## Install on cPanel

Needs PHP 8.1 or newer (cPanel › *Select PHP Version* or *MultiPHP Manager*), with the `pdo_sqlite`, `mbstring`, `dom` and `gd` extensions turned on. They usually are.

1. On GitHub, click **Code › Download ZIP**.
2. In cPanel, open **File Manager**, go to `public_html` (or a subfolder such as `public_html/quotes`, or a subdomain's folder) and **Upload** the ZIP.
3. Right-click the ZIP › **Extract**. Move the files out of the extracted `waterproofing-invoice-generate-main` folder if you want the app at the folder root.
4. Make sure the folders `data` and `uploads` are writable (permissions 755 is normally enough on cPanel).
5. Open the site in your browser. The first screen asks you to choose a password. That's it.

Use **https** (cPanel › *SSL/TLS Status* › AutoSSL), because phones only allow sharing files to WhatsApp from secure sites.

### Using MySQL instead of SQLite (optional)

SQLite needs no setup and is fine for thousands of quotations. If you prefer MySQL:

1. cPanel › **MySQL Databases**: create a database and a user, and add the user to the database with all privileges.
2. Copy `config.sample.php` to `config.php`, set `'db_driver' => 'mysql'` and fill in the database name, user and password.
3. Reload the site; the tables are created automatically.

### Updating later

Download the new ZIP and upload/extract it over the old files. Your data lives in `data/` and your uploaded images in `uploads/`, which updates don't touch. Download a backup from **Settings** first anyway.

## Adding a new letterhead

1. Make a blank page with only the letterhead (header, footer, watermark). From Word: delete the text, **File › Save As › PDF**, then convert the page to PNG (for example with an online "PDF to PNG" tool), or ask your designer for a PNG/JPG.
2. In the app: **Letterheads › Add**, upload the image, enter the company name and signer.
3. Press **Preview PDF**. If the text overlaps the header or footer, change the **Top** or **Bottom** margin (in mm) and preview again.

## Files

| Path | What it is |
| --- | --- |
| `index.php` | History list with search |
| `edit.php` | Create / edit a document |
| `view.php` | Document page: PDF, WhatsApp, duplicate, make bill |
| `letterheads.php`, `services.php`, `settings.php` | Management screens |
| `pdf.php`, `s.php` | PDF download (logged in) and the private share link |
| `templates/document.php` | The PDF layout |
| `inc/seed.php` | Starting letterheads and services |
| `data/` | Database (SQLite) – keep private, back it up |
| `uploads/` | Letterhead and signature images |
| `vendor/` | Dompdf (PDF library), included so no Composer is needed on the server |
