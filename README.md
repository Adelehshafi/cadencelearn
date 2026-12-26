# CadenceLearn

A live education platform in Laravel: shared booking calendar, self-hosted online classes, pattern SMS, protected course files, and a wallet that always adds up.

**[Open the live demo](https://adelehshafi.github.io/cadencelearn/)** · **[نسخهٔ فارسی](https://adelehshafi.github.io/cadencelearn/?lang=fa)** · [توضیحات فارسی](README.fa.md)

[![Check](https://github.com/Adelehshafi/cadencelearn/actions/workflows/check.yml/badge.svg)](https://github.com/Adelehshafi/cadencelearn/actions/workflows/check.yml)

![CadenceLearn overview](docs/overview.jpg)

> **What is real:** the Laravel code in [`backend-laravel/`](backend-laravel) runs, and its 58 tests can be repeated by anyone. The demo page imitates that code in your browser with sample data. No real payment, SMS gateway, classroom server, or AI model is connected.

## Try it in two minutes

1. Press **Try to double-book a class**. Two students ask for the same hour. One is booked, and the other gets `409` and is not charged.
2. Open **Live classroom**, enter the running class, and use **Is your server enough for live classes?** with your own server's numbers.
3. Switch to **Instructor**, open **Course files**, upload several files, and try `shell.php`.
4. In **Wallet**, top up, then send the same payment notice again. The balance stays the same.
5. Open **Inspector** to see every request and the Laravel code before and after.

## What it covers

| Need | What it does | Code | Test |
| --- | --- | --- | --- |
| Student and instructor calendar | Row lock plus a unique rule, moving, cancelling, refunds | [BookingService](backend-laravel/app/Services/BookingService.php) | [Booking](backend-laravel/tests/Feature/BookingTest.php), [Concurrency](backend-laravel/tests/Feature/ConcurrencyTest.php) |
| Classes on your own server | Signed BigBlueButton links, roles, recordings, clear answer when the server is busy | [BigBlueButtonService](backend-laravel/app/Services/BigBlueButtonService.php) | [Classroom](backend-laravel/tests/Feature/ClassroomTest.php) |
| SMS and reminders | Approved patterns, retries with growing waits, no reminder for a cancelled class | [PatternSmsService](backend-laravel/app/Services/PatternSmsService.php), [job](backend-laravel/app/Jobs/SendSessionReminderJob.php) | [SMS](backend-laravel/tests/Feature/SmsTest.php) |
| Many files from instructors | Upload in parts, pause and resume, content checks, five-minute links | [CourseMediaService](backend-laravel/app/Services/CourseMediaService.php) | [Media](backend-laravel/tests/Feature/CourseMediaTest.php) |
| Wallet and payments | Append-only ledger, repeated notices ignored, Zarinpal verification on the server | [WalletService](backend-laravel/app/Services/WalletService.php), [gateway](backend-laravel/app/Services/ZarinpalGateway.php) | [Money](backend-laravel/tests/Feature/MoneyTest.php) |
| AI help for lessons | Answers only from the course and names the lesson and minute | [AiTeachingAssistantService](backend-laravel/app/Services/AiTeachingAssistantService.php) | [Assistant](backend-laravel/tests/Feature/AssistantTest.php) |

## How the parts fit

```mermaid
flowchart LR
  B[Browser] --> L[Laravel application]
  L --> D[(MySQL: locks and ledger)]
  L --> Q[Redis queues]
  Q --> S[Pattern SMS gateway]
  L --> F[Private file storage]
  L -- signed links --> C[BigBlueButton on its own server]
  C -- recording ready --> L
  P[Payment gateway] <--> L
```

The classroom has its own server because the [official guide](https://docs.bigbluebutton.org/administration/install/) asks for a clean, dedicated machine with 8 cores, 16 GB of memory, and 250 Mbit/s. A full class then cannot slow down bookings.

## Problems it is built to survive

| Problem | Answer |
| --- | --- |
| Two people book one slot at the same moment | One `201`, the rest `409`. Tested with six real PHP processes |
| One wallet pays for several sessions at once | Stops at the real balance with `402` |
| A connection drops after the booking was saved | The retry returns the same booking |
| The payment gateway sends a notice twice, or somebody forges one | `duplicate_ignored`, or `401` |
| Somebody changes a code in the address | `403` |
| `shell.php.pdf`, or PHP code inside a file named `.pdf` | `422`, and the file is deleted |
| The SMS gateway is busy | The message waits 30 seconds, then 2, 10, and 30 minutes |
| The classroom server does not answer | `503` with a time to try again. The booking stays |

## Run the Laravel code

PHP 8.2 or later with Composer. SQLite is enough to try it.

```bash
cd backend-laravel
composer run setup      # installs, migrates, prints the sample logins
php artisan serve
composer run check      # code style, static analysis, 58 tests
```

GitHub runs the same tests on SQLite and on MySQL 8.4 after every change. To see the demo offline, open `index.html`. It needs no build step.

## Not included

- A production deployment. The steps are in the [server and handover guide](docs/takeover.md).
- Real accounts for payment, SMS, or AI. The adapters are tested with sample responses, so each needs a trial with your own account first.
- A web front end for the Laravel API. The demo page shows the intended screens.
- An outside security or accessibility audit.

Laravel 12 is used because version 11 no longer gets security fixes.

## License

[MIT](LICENSE). Fonts are under the [OFL](fonts/OFL.txt). BigBlueButton is a trademark of BigBlueButton Inc., and this project is not affiliated with it.

Built by [Mohammad Rahimi](https://adelehshafi.github.io/).
