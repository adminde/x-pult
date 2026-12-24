# SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later

app_name := $(shell sed -n 's:.*<id>\(.*\)</id>.*:\1:p' appinfo/info.xml | head -n 1)
version := $(shell sed -n 's:.*<version>\(.*\)</version>.*:\1:p' appinfo/info.xml)
build_dir := build
artifact := $(build_dir)/artifacts/$(app_name)-$(version).tar.gz

.PHONY: all build appstore clean

all: build

# Production frontend build into js/, css/ and dist/, which the tarball needs.
build:
	npm ci
	npm run build

# Release tarball: the app directory minus everything in .nextcloudignore, with the
# top-level directory named after the app id (what occ expects). It is not checked against
# the app store schema, which demands a max-version that info.xml leaves out on purpose, so
# that an upgrade of Nextcloud never disables the app.
appstore: build
	rm -rf $(build_dir)/$(app_name)
	mkdir -p $(build_dir)/artifacts $(build_dir)/$(app_name)
	rsync -a --exclude-from=.nextcloudignore ./ $(build_dir)/$(app_name)/
	tar -czf $(artifact) -C $(build_dir) $(app_name)
	@echo "$(artifact)"
	@tar -tzf $(artifact) | grep -cE '\.(php|mjs|css|xml)$$' | xargs printf '%s runtime files packaged\n'

clean:
	rm -rf $(build_dir) node_modules vendor
