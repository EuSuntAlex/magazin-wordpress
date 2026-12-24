#!/bin/bash
# WP-CLI pe magazinul local: bin/wp.sh magazin verifica
source "$(dirname "$0")/_comun.sh"; porneste_db; wp "$@"
