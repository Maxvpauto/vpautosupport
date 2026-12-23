#!/bin/bash
set -euo pipefail
cd /var/www/html/glpi
glpi() { runuser -u www-data -- php bin/console "$@" -n --lang=en_GB; }
b=${1:?Indiquer le répertoire de sauvegarde}
[[ "$b" =~ ^/var/backups/vpautosupport-1\.0\.0-[a-zA-Z0-9]{8}$ ]]
test ! -L "$b" && test "$(stat -c %u "$b")" = 0 || exit 1
p=plugins/vpautosupport
test -f "$b/original/setup.php"
test ! -e "$b/version-1.1.0"
glpi plugin:list | grep -E 'vpautosupport.*1\.1\.0.*Enabled'
glpi plugin:deactivate vpautosupport
mv "$p" "$b/version-1.1.0"
cp -a "$b/original" "$p"
glpi plugin:install --force vpautosupport
glpi plugin:activate vpautosupport
glpi plugin:list | grep -E 'vpautosupport.*1\.0\.0.*Enabled'
