# Gestion de projets — tâches de build et de packaging
app_name := gestionprojets
version := $(shell sed -n 's:.*<version>\(.*\)</version>.*:\1:p' appinfo/info.xml)
build_dir := $(CURDIR)/build
package_dir := $(build_dir)/package/$(app_name)

.PHONY: all deps build test lint appstore clean

all: deps build

deps:
	composer install --no-interaction
	npm ci

build:
	npm run build

test:
	vendor/bin/phpunit -c tests/phpunit.xml

lint:
	composer run lint
	vendor/bin/psalm --no-cache --threads=4

# Archive prête à installer : apps/gestionprojets (ou custom_apps) d'un serveur Nextcloud
appstore: build
	rm -rf $(build_dir)
	mkdir -p $(package_dir)
	cp -r appinfo lib templates img css js l10n LICENSE README.md CHANGELOG.md $(package_dir)/
	rm -f $(package_dir)/js/*.map
	tar -czf $(build_dir)/$(app_name)-$(version).tar.gz -C $(build_dir)/package $(app_name)
	@echo "Archive : $(build_dir)/$(app_name)-$(version).tar.gz"

clean:
	rm -rf $(build_dir) js
