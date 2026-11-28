# Packaging and deployment
For development follow README.md. Compose is local-only. For staging, install compatible WordPress, PHP 8.3 and MariaDB 11.4 on the host. Enable HTTPS and Persian site language. From the repository root create two conventional installable archives:

```sh
(cd wp-content/themes && zip -qr ../../qotbimeh.zip qotbimeh)
(cd wp-content/plugins && zip -qr ../../qotbimeh-core.zip qotbimeh-core)
```

Upload each through its corresponding WordPress installer and activate. Verify the RTL page, local font and schema option. Before updates, back up database and files together and verify restoration on staging. Roll back code and matching database backup together when a migration changes data. Require explicit approval for production.
