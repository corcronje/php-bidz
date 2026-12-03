Bidz
====

Bidz is an online auction application for earthmoving, agricultural and mining
equipment. It is being developed for a single auctioneer organization.

The initial development target is a small PHP 5.2 and MySQL application with
separate page entry points, model classes and PHP view templates. JavaScript
will be an enhancement, not a requirement for using the site.

Development begins on 11 January 2008. The MVP delivery window runs from
May 2008 through November 2009, with the initial target being an end-to-end
auction workflow for the May 2008 sale season. Reporting updates are planned
for January through March 2010.

Public sharing and use
----------------------

This repository is shared publicly as-is. It has been reviewed with AI
assistance to help identify and remove confidential information, but that
review is not a guarantee that none remains. Do not add credentials or real
personal data.

Bidz is a defunct, obsolete codebase provided for historical reference only.
Do not deploy the application or make a running instance accessible from the
public internet. Do not use it to store confidential information.

Keyboard navigation
-------------------

On pages using the shared layout, press Tab to reveal the Skip to content link.
Press Enter to move past the navigation to the page content. This works without
JavaScript.

Database setup
--------------

Requires PHP 5.2 with PDO and PDO_MYSQL and MySQL 5.0 with InnoDB. Create an
empty database and a database user with schema creation and application
read/write privileges. Use a private database server; do not expose credentials
or the local config to the web. The connection uses MySQL's three-byte utf8.

Copy config/database.example.php to config/database.php and edit it, or set
BIDZ_DB_HOST, BIDZ_DB_PORT, BIDZ_DB_NAME, BIDZ_DB_USER, BIDZ_DB_PASSWORD and
BIDZ_IMAGE_STORAGE_DIR in the environment. Values in the local file override
environment values. Without either, database defaults are 127.0.0.1:3306,
database/user bidz and an empty password. The local file is ignored by Git;
restrict its filesystem permissions.

Run from the project directory:

    php scripts/migrate.php

Separate PHP entry points can require includes/bootstrap.php, then call
Database::getConnection() for the shared PDO connection. Exceptions are enabled;
callers must handle errors without exposing credentials or SQL to visitors.

Private image storage
---------------------

Set image_storage_dir in config/database.php to an existing, writable directory
outside the web document root. The example uses /var/lib/bidz/images; create it
and grant write access only to the application account. Image names are
generated and files are stored as private JPEGs; do not serve this directory
directly. The application rejects storage paths inside the document root.

Set upload_max_filesize to at least 10M, post_max_size above the total request
limit you intend to allow (for five maximum-size images, use more than 50M),
and max_file_uploads to at least five. The application enforces its per-image
10 MB and five-image limits and rejects requests exceeding post_max_size.

Application setup
-----------------

Set date.timezone in php.ini to the auction site's IANA timezone; the usual
South African setting is Africa/Johannesburg. Auction start inputs and displays
use that timezone, while database DATETIME values remain UTC.

Run scripts/provision_first_admin.php from a trusted terminal after migrations.
It creates only the first administrator, generates a one-time random password,
and prints it once; capture the output securely. See ADMIN_BIDDERS_SETUP.txt
and ACCOUNT_SETUP.txt for account, HTTPS, session, and recovery requirements.
Installations must use HTTPS and keep application logs and backups restricted.

Backups
-------

Back up the database, private image directory and local configuration. For a
consistent database-and-image backup, temporarily stop web writes while
capturing both. For example, with the application database account:

    mysqldump --single-transaction --default-character-set=utf8 -h 127.0.0.1 -u bidz -p bidz > bidz.sql
    tar -czf bidz-images.tar.gz -C /var/lib/bidz/images .

Use the configured image_storage_dir in place of /var/lib/bidz/images. Keep
database and image archives together as one dated backup set; protect them
because they contain bidder data and equipment photographs. Back up
config/database.php separately in restricted storage and never include it in a
public or web-accessible archive. Keep multiple protected copies and test
restores regularly.

To restore, stop web writes, restore the SQL dump into the intended database,
and extract the matching image archive into the configured private image
directory. Restore the matching local configuration, verify ownership and
permissions, and check the site before resuming writes. A database-only restore
can leave image references without files, and an image-only restore can leave
unreferenced files.

Migrations and recovery
-----------------------

The runner executes migrations/*.sql in filename order, records SHA-1 checksums
in schema_migrations, and serializes runners for the same database with a MySQL
named lock. Name new files NNN_description.sql and never edit, remove or insert
before an applied migration. Ordinary SQL statements must end in semicolons;
stored routines, DELIMITER commands and MySQL executable comments are not
supported. Backslashes in quoted SQL are also rejected; use doubled quote
characters instead. The migration account needs CREATE, ALTER, INDEX, REFERENCES
and other privileges required by the SQL, plus SELECT and INSERT on the history.

MySQL DDL commits implicitly: a failed migration may leave partial changes and
is not recorded as applied. Stop all migration runners and restore a verified
backup, or manually undo all changes made by the failed file after inspecting
the database. Then rerun the original migration. Never simply mark a partial
migration applied. For a failed fresh install, dropping and recreating the empty
database is an alternative. Investigate checksum/history errors rather than
overwriting the history. Back up the database before upgrades.

All DATETIME values are UTC by application convention; callers must supply
them explicitly. Money is stored as unsigned integer cents, not floating point.
Handle large BIGINT values as decimal strings on 32-bit PHP. An auction item
belongs to one lot in the same auction; reserve and opening amounts and status
belong to that auction item, while bids are its history. A NULL reserve means
no reserve. The application must enforce role, blocked-state, terms, bidding,
JPEG validation, queue claiming and retry rules. Foreign keys restrict deletion
of referenced records. Queue deduplication applies to non-NULL keys; NULL allows
independent messages.

The current source includes bidder accounts, administrator bidder management,
equipment and private image management, public auction browsing, auction/lot
management, interest registration, transactional bidding and acceptance, and
a persistent mail queue with a CLI worker. Administrator bidder search matches
partial first name, last name, email, company and phone values. The
administrator auction report is
linked from Manage auctions and requires an active administrator on each
request. It covers all auctions by default; the auction selector restricts all
report sections to one auction, including closed auctions. Invalid or unknown
auction IDs are rejected. Listed means an auction item whose status is
not withdrawn; stock is the sum of listed reserves, with no reserve counted as
zero. Sold means listed with sold status; sales use the accepted bid, not
necessarily the highest historical bid. A warning identifies sold items with
no accepted bid. Sale value divided by stock value is undefined when stock is
zero and differs from the percentage of listed items sold. Percentages are
rounded half up to two decimal places. Top sales are ordered by accepted amount
descending, then auction item ID ascending. Bid history and highest bids include
all statuses, including withdrawn and unsold; bidless items appear in the latter.
Highest-bid ties use ascending bid ID. Report data includes private bidder and
reserve information; protect administrator accounts and access over HTTPS.
See DEPENDENCIES.TXT for third-party licenses and release dates. PHP 5.2 is the
compatibility target but is not available on the development machine, so
runtime compatibility is unverified.
