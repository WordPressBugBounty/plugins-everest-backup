'use strict';

var gulp = require('gulp');
var sass = require('gulp-sass')(require('sass'));
const minifyCSS = require('gulp-clean-css');
var rename = require('gulp-rename');

function handleScssBuild() {
    return gulp.src("assets/scss/**/*.scss")
        .pipe(sass().on('error', sass.logError))
        .pipe(gulp.dest('assets/css/'));
}

function handleMinifyCSS() {
    return handleScssBuild()
    .pipe(gulp.src("assets/css/*.css"))
    .pipe(rename('admin.min.css'))
    .pipe(minifyCSS())
    .pipe(gulp.dest('assets/css/'))
}

gulp.task('sass', handleScssBuild);
gulp.task('sass:minify', handleMinifyCSS);
gulp.task('sass:watch', () => gulp.watch('assets/scss/**/*.scss', handleMinifyCSS));
