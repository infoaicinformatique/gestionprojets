const path = require('path')
const webpackConfig = require('@nextcloud/webpack-vue-config')

webpackConfig.entry = {
	main: path.join(__dirname, 'src', 'main.js'),
	admin: path.join(__dirname, 'src', 'admin.js'),
	personal: path.join(__dirname, 'src', 'personal.js'),
	// Web-app mobile (écran d'accueil du téléphone)
	mobile: path.join(__dirname, 'src', 'mobile.js'),
	// Portail client (page publique, lien secret)
	portal: path.join(__dirname, 'src', 'portal.js'),
	// Intégrations chargées dans Talk et dans Files
	talk: path.join(__dirname, 'src', 'talk.js'),
	files: path.join(__dirname, 'src', 'files.js'),
}

// vue-loader 15 (Vue 2) importe un export par défaut des styles : on passe style-loader
// et css-loader en CommonJS pour éviter des avertissements « export 'default' not found ».
const LOADERS = ['style-loader', 'css-loader']
for (const rule of webpackConfig.module.rules) {
	if (!Array.isArray(rule.use)) continue
	rule.use = rule.use.map((u) => (LOADERS.includes(u) ? { loader: u, options: { esModule: false } } : u))
}

// Avertissement connu et sans effet de vue-loader 15 avec css-loader 7 (styles injectés normalement)
webpackConfig.ignoreWarnings = [...(webpackConfig.ignoreWarnings || []), /export 'default' \(imported as 'style\d+'\) was not found/]

module.exports = webpackConfig
