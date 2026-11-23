<?php

// Stubs des classes de l'application DAV de Nextcloud utilisées pour l'analyse statique.

namespace OCA\DAV\CalDAV\Integration {

	interface ICalendarProvider {
		public function getAppId(): string;

		/** @return ExternalCalendar[] */
		public function fetchAllForCalendarHome(string $principalUri): array;

		public function hasCalendarInCalendarHome(string $principalUri, string $calendarUri): bool;

		public function getCalendarInCalendarHome(string $principalUri, string $calendarUri): ?ExternalCalendar;
	}

	abstract class ExternalCalendar implements \Sabre\CalDAV\ICalendar, \Sabre\DAV\IProperties {
		public function __construct(string $appId, string $calendarUri) {
		}

		final public function getName() {
			return '';
		}

		final public function setName($name) {
		}

		final public function createDirectory($name) {
		}
	}
}

namespace OCA\DAV\CalDAV {
	class Plugin {
		public const NS_CALDAV = 'urn:ietf:params:xml:ns:caldav';
	}
}

namespace OCA\DAV\CardDAV\Integration {

	interface IAddressBookProvider {
		public function getAppId(): string;

		/** @return ExternalAddressBook[] */
		public function fetchAllForAddressBookHome(string $principalUri): array;

		public function hasAddressBookInAddressBookHome(string $principalUri, string $uri): bool;

		public function getAddressBookInAddressBookHome(string $principalUri, string $uri): ?ExternalAddressBook;
	}

	abstract class ExternalAddressBook implements \Sabre\CardDAV\IAddressBook, \Sabre\DAV\IProperties {
		public function __construct(string $appId, string $uri) {
		}

		final public function getName() {
			return '';
		}

		final public function setName($name) {
		}

		final public function createDirectory($name) {
		}
	}
}
