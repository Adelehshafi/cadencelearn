# Taking over and running an existing Laravel platform

A working order for finishing a Laravel education platform that somebody else started. Commands are examples for Ubuntu and need your own names and paths. They have not been run against your server.

## 1. Before any change

- Copy the code, database, uploaded files, and `.env`. Restore the copy on another machine once. A backup that was never restored is only a hope.
- Put the code in Git if it is not there yet, exactly as it runs today. Change any password or key that was ever committed.
- Make a staging site with its own database and with test payment and SMS keys.

## 2. Reading the project

| Look at | Question |
| --- | --- |
| `php artisan about`, `composer outdated`, `composer audit` | Are Laravel and its packages still supported and safe? |
| `php artisan route:list --except-vendor` | What exists, and what has no permission check? |
| Migrations and the real database | Do they match? Are money and time stored exactly? |
| `storage/logs`, failed jobs, `php artisan schedule:list` | What fails quietly today? |
| Payment callback | Does the server ask the gateway before it adds money? |
| Uploaded files | Can anybody open them with a link? |

The result is one short report: healthy, risky, missing, and the order of work.

## 3. Order of work

1. Problems that lose money or data.
2. Calendar and booking, because classes, payment, and reminders depend on it.
3. SMS and notifications.
4. File uploads for instructors.
5. The classroom server, with a trial class before the first paid one.
6. Content and small corrections.

Each part goes to staging with its tests, is tried by the owner, and then goes live.

## 4. The classroom server

From the BigBlueButton 3.0 [installation guide](https://docs.bigbluebutton.org/administration/install/):

- A clean, dedicated Ubuntu 22.04 server. No other website or control panel on ports 80 and 443
- 8 processor cores, 16 GB of memory, 250 Mbit/s or more in both directions
- UDP ports 16384 to 32768 open, a domain name, and an SSL certificate

One such server is expected to hold about 200 people at once. If the website already runs on the purchased server, keep one of them there and move the other. A small server is enough for most websites, so the larger one usually goes to the classes.

Laravel needs only two values, `BBB_BASE_URL` and `BBB_SECRET`. `bbb-conf --secret` prints them on the classroom server. BigBlueButton recordings can be opened by anyone who has the playback address, so protect that address or the playback server if recordings are paid content.

## 5. The website server

```ini
; /etc/supervisor/conf.d/cadence.conf
[program:cadence-default]
command=php /var/www/cadence/artisan queue:work redis --queue=default --max-time=3600
numprocs=1
autostart=true
autorestart=true
stopwaitsecs=120
user=www-data

[program:cadence-sms]
command=php /var/www/cadence/artisan queue:work redis --queue=sms --timeout=30 --max-time=3600
numprocs=1
autostart=true
autorestart=true
stopwaitsecs=60
user=www-data
```

```cron
* * * * * cd /var/www/cadence && php artisan schedule:run >> /dev/null 2>&1
30 2 * * * /usr/local/bin/cadence-backup
```

Release from a tested commit:

```bash
php artisan down --retry=30
git fetch && git checkout --detach <tested-commit>
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
php artisan queue:restart
php artisan up
```

Write down the previous commit before each release. That is the way back. Migrations that delete columns go in a later release, after the new code has proved itself.

Checklist: `APP_DEBUG=false`, HTTPS only, database closed to the internet, firewall on, daily backup copied to another place, alert for failed jobs, and `php artisan wallets:audit` every night. On MySQL with binary logging, creating the ledger triggers needs `log_bin_trust_function_creators=1` or an administrator account.

## 6. Handover

The owner has administrator access to the server, domain, Git repository, SMS panel, and payment gateway. Setup, release, and restore steps are written down. The project can then continue with any developer.
