import { generateFilePath } from '@nextcloud/router'

// Les morceaux chargés à la demande (modales, vues) sont cherchés là où l'application est réellement installée :
// apps/ ou custom_apps/ (Nextcloud AIO, installations depuis une archive), et non toujours dans /apps/.
// eslint-disable-next-line no-undef, camelcase
__webpack_public_path__ = generateFilePath('gestionprojets', '', 'js/')
