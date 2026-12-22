// Require modules.
const path = require("path");
const wpPot = require('wp-pot');
var DirArchiver = require('dir-archiver');
var pkg = require('./package.json');
const fs = require('fs');
const handleBars = require('handlebars');

const captilize = (str, delimiter = '-', glue = '_') => {

	//split the above string into an array of strings
	//whenever a blank space is encountered

	const arr = str.split(delimiter);

	//loop through each element of the array and capitalize the first letter.

	for (var i = 0; i < arr.length; i++) {
		arr[i] = arr[i].charAt(0).toUpperCase() + arr[i].slice(1);
	}

	//Join all the elements of the array back into a string
	//using a blankspace as a separator
	const str2 = arr.join(glue);
	return str2;
}

const generate = (files) => {
	Object.keys(files).forEach(function (fileFrom, index) {

		const fileTo = files[fileFrom];

		fs.readFile(fileFrom, 'utf8', function (err, data) {
			if (err) {
				return console.log(err);
			}

			const template = handleBars.compile(data);

			const result = template(pkg);

			fs.writeFile(fileTo, result, "utf8", function (err) {
				if (err) return console.log(err);
			});
		});
	});
}


// Create an array with the files and directories to exclude.
let excludes = [

	// Config files.
	'.DS_Store',
	'.stylelintrc.json',
	'.eslintrc',
	'.editorconfig',
	'webpack.config.js',
	'tsconfig.js',

	// Git related files and folders.
	'.git',
	'.gitattributes',
	'.github',
	'.gitignore',

	// JSON related files.
	'composer.json',
	'package-lock.json',
	'package.json',
	'tsconfig.json',

	// Others.
	'README.md',
	'gulpfile.js',
	'build.js',
	'composer.lock',
	'yarn.lock',
	'.travis.yml',
	'phpcs.xml.dist',

	// Handlebars.
	'hbs',

	// Folders.
	'node_modules',
	'assets/scss',
	'assets/ts',
	'bash',
	'tests'

];

const zipName = `${pkg.name}.zip`;

// const customFlags = process.argv.slice(2);
// switch (customFlags[0]) {
// 	case '--include-src':
// 		excludes = excludes.filter(item => item !== 'app');
// 		break;
// 	default:
// }

excludes = [...excludes, zipName];

generate({
	'./hbs/everest-backup.hbs': 'everest-backup.php',
	'./hbs/readme.hbs': 'readme.txt',
});

/**
 * Generate pot file.
 */
wpPot({
	destFile: `./languages/${pkg.name}.pot`,
	domain: pkg.name,
	package: captilize(pkg.name, '-', ' '),
	src: '**/*.php'
});

const zipPath = path.join(__dirname, zipName);
const archive = new DirArchiver(__dirname, zipPath, excludes);

// Create the zip file.
archive.createZip();
