# CV Screening

CV Screening helps a hiring team find the right people in a large pile of CVs. Upload the CVs, describe who you need in plain words, and see who matches and why. Then put the best people on a shortlist, call them, and download their CVs as a ZIP.

The system never rejects or contacts anyone by itself. People make every decision.

![A shortlist with phone numbers, WhatsApp buttons, stages and ZIP download](docs/images/shortlist.png)

*All people and phone numbers in the pictures are invented.*

## What it does

- **Bulk upload:** ZIP files with folders, or separate PDF, DOC, DOCX, JPG and PNG files. Scanned CVs are read with OCR.
- **Search in plain words:** English, Urdu or Roman Urdu, for example "accounts and HR, minimum 2 years, Lahore".
- **Clear reasons:** every result shows its score, the years of experience, a line from the CV as proof, and what is missing.
- **Separate shortlists:** each requirement has its own list, with hiring stages from New to Selected.
- **Easy contact:** press to call, open WhatsApp or copy the number.
- **Downloads:** one CV, chosen people, a whole list or several lists as ZIPs. Each ZIP has an Excel summary.
- **Complete deletion:** remove a person, a whole import or every CV, including the files.
- **Works on phones, tablets and computers.**

![Search results with the reasons for each match](docs/images/search.png)

## How it works

1. **Upload** the CVs. They are read in the background.
2. **Describe** the person you need.
3. **Check** the matches and open the CVs.
4. **Shortlist** the people you want.
5. **Call** them, or **download** their CVs.

Step-by-step guides with pictures: [English](docs/User%20Guide%20-%20English.html) and [Roman Urdu](docs/User%20Guide%20-%20Roman%20Urdu.html). GitHub shows these files as code, so download them and open them in a browser. They are also linked in the app's menu.

How the system is built and how CVs are protected, with diagrams: [Architecture and security (Roman Urdu)](docs/Architecture%20-%20Roman%20Urdu.html).

## User roles

| | Admin | HR | Manager | Viewer |
|---|:---:|:---:|:---:|:---:|
| Search and view CVs | Yes | Yes | Yes | Yes |
| Shortlist and download | Yes | Yes | Yes | No |
| Upload CVs and correct details | Yes | Yes | No | No |
| Delete CVs | Yes | No | No | No |
| Manage users and settings | Yes | No | No | No |

## Install on Windows

You need [XAMPP](https://www.apachefriends.org) or Laragon with **PHP 8.4 or newer**, **MySQL 8 or MariaDB 10.6 or newer**, and [Node.js](https://nodejs.org) 22 or newer.

1. Install the programs that read CVs, in PowerShell:

   ```powershell
   winget install oschwartz10612.Poppler
   winget install UB-Mannheim.TesseractOCR
   winget install TheDocumentFoundation.LibreOffice   # optional, only for old .doc files
   ```

2. Start MySQL and create a database:

   ```sql
   CREATE DATABASE cv_screening CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

3. Copy `.env.example` to `.env` and set:
   - the `DB_` values for your database
   - `ADMIN_EMAIL`, the email of the first Admin
   - the full paths of `pdftotext.exe`, `pdftoppm.exe` and `tesseract.exe`, with forward slashes. Git for Windows has its own older `pdftotext`, so give the full Poppler path.

4. Run `setup.bat`. If you left `ADMIN_PASSWORD` empty, it shows a random Admin password once. Write it down.
5. Run `start.bat` and open <http://127.0.0.1:8000>. Keep its windows open while you work.

After the first setup, start MySQL and run `start.bat` each time you want to use the system.

To install on a server, see [Deploying on an Ubuntu server](docs/DEPLOYMENT.md).

## AI is optional

| | Basic mode | AI mode |
|---|---|---|
| Needs a key | No | Yes, from the [Claude Console](https://platform.claude.com) |
| Cost | Free | Paid to Anthropic, by use |
| How it reads CVs | Keywords and patterns | Claude models, better with unusual layouts |
| Where CV text goes | Stays on your computer or server | Sent to Anthropic |

To turn AI on, sign in as Admin, paste the key on the **Dashboard** and press **Test AI**. No restart is needed.

- A pasted key is saved encrypted with `APP_KEY`. If `APP_KEY` changes, paste the key again. You can use `ANTHROPIC_API_KEY` in `.env` instead; a pasted key is used first.
- Each CV is sent once, as text, and again only if someone asks for it to be read again. Searches use saved data; only the search sentence is sent.
- Choose the model in **Settings > AI**. Smaller models cost less. Compare a few CVs before you switch.
- Claude Opus 5.6, the default, requires 30-day data retention at Anthropic. Say so in your privacy notice.
- If a safety filter declines a request, another Claude model may answer it.

## How matching works

- **Full match** meets every requirement. **Partial match** meets some and shows what is missing. **Check manually** holds CVs that could not be read well or have unknown facts, such as missing dates.
- Work counts as experience only when a job on the CV shows it. If it is only named under skills, the person is a partial match.
- Jobs that overlap are counted once.

## Privacy and security

- CVs are kept in private storage and are served only to signed-in people with permission.
- Sign-ins, failed sign-ins, views, downloads, changes and deletions are recorded in an activity log.
- After 5 wrong passwords, sign-in is blocked for 5 minutes. A page left alone for 30 minutes signs out (`IDLE_MINUTES` in `.env`).
- A strict content security policy lets pages run only this app's scripts and talk only to this app.
- Gender, age, religion, marital status, ethnicity, disability, photo and nationality are never used for matching.
- Text inside a CV is treated as data, so instructions hidden in a CV are not followed.
- Old candidates can be deleted automatically after a number of months you choose.

**Never commit `.env`, passwords, API keys or real CVs.** `.env` is already ignored by Git, and `.env.example` holds only empty or sample values.

## For developers

Built with Laravel 13, Livewire 4, Tailwind CSS 4 and MySQL or MariaDB.

| Folder | What is in it |
|---|---|
| `app/Livewire` | The screens |
| `app/Services` | Reading, matching, shortlisting and downloads |
| `app/Services/Ai` | The AI connection |
| `app/Jobs` | Background work |
| `resources/views` | Page templates |
| `tests` | Automated tests |
| `docs` | User guides and server setup |

`php-ini/cv.ini` turns on the `zip` and `intl` extensions for this app only. Before running `php` yourself in PowerShell, set it for that window:

```powershell
$env:PHP_INI_SCAN_DIR = "$PWD\php-ini"
```

**Tests** use invented CVs and a fake AI. Create a database called `cv_screening_test`, then run:

```
php vendor/bin/pest --parallel
```

The OCR tests are skipped if Tesseract or Poppler is missing.

**Background work** is started by `start.bat`. To run it by hand, use a separate window for each:

```
php artisan queue:work --timeout=1800
php artisan schedule:work
```

After changing code or `.env`, run `php artisan queue:restart` and start the workers again. `start.bat` starts them again for you.

| Scheduled command | What it does | Runs |
|---|---|---|
| `cv:cleanup` | Deletes ZIPs after 24 hours, abandoned uploads and temporary files | Hourly |
| `cv:refresh` | Updates experience totals for people still in a job | Daily |
| `cv:retention` | Deletes old candidates, if a period is set | Daily |

To add another AI provider, implement `App\Contracts\AiProvider` and bind it in `AppServiceProvider`.

## Common problems

| Problem | What to do |
|---|---|
| The page does not open | Start MySQL, then run `start.bat` again. |
| CVs stay unread | The "CV reader" windows were closed. Close everything and run `start.bat` again. |
| An old `.doc` file fails | Install LibreOffice, or save the file as PDF or DOCX. |
| A scanned CV fails | Check the Tesseract and Poppler paths in `.env`. |
