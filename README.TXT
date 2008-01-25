Bidz
====

Bidz is an online auction application for earthmoving, agricultural and mining
equipment. It is being developed for a single auctioneer organization.

The initial development target is a small PHP 5.2 and MySQL application with
separate page entry points, model classes and PHP view templates. JavaScript
will be an enhancement, not a requirement for using the site.

Development begins on 11 January 2008. The first release target is an
end-to-end auction workflow for the May 2008 sale season.

Database setup
--------------

Requires PHP 5.2 with PDO and PDO_MYSQL and MySQL 5.0 with InnoDB. Create an
empty database and a database user with schema creation and application
read/write privileges. Use a private database server; do not expose credentials
or the local config to the web. The connection uses MySQL's three-byte utf8.

Copy config/database.example.php to config/database.php and edit it, or set
BIDZ_DB_HOST, BIDZ_DB_PORT, BIDZ_DB_NAME, BIDZ_DB_USER and BIDZ_DB_PASSWORD
in the environment. The local file overrides environment values. Without
either, defaults are 127.0.0.1:3306, database/user bidz and an empty password.
The local file is ignored by Git; restrict its filesystem permissions.

Run from the project directory:

    php scripts/migrate.php

Separate PHP entry points can require includes/bootstrap.php, then call
Database::getConnection() for the shared PDO connection. Exceptions are enabled;
callers must handle errors without exposing credentials or SQL to visitors.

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
independent messages. No mail worker or auction workflow is included.
