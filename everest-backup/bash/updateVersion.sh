#!/bin/bash

# Extract WordPress version from: ../../../../wp-includes/version.php
WP_VERSION=$(cat ../../../wp-includes/version.php \
	| grep wp_version \
	| awk -F' ' '{ print $3 }' \
	| sed 's/[",]//g' \
	| tr -d "[[:lower:][:space:][='=][=;=]]" \
	| cut -c 1-3 )

# Get current version.
CURRENT_VERSION=$(node -p "require('./package.json').version")

# Get current tested upto from package.json file.
CURRENT_TESTED_UPTO=$(node -p "require('./package.json').testedUpTo")

# Ask required values.
echo " "
echo "== Answer below questions. Hit enter to skip =="
echo " "

read -p "Enter new version ( Default: $CURRENT_VERSION ): " NEW_VERSION

echo " "

read -p "Tested Upto ( Current: $CURRENT_TESTED_UPTO, Your WP Version: $WP_VERSION ): " NEW_TESTED_UPTO

echo " "

# Set default values.
NEW_VERSION=${NEW_VERSION:-"$CURRENT_VERSION"}
NEW_TESTED_UPTO=${NEW_TESTED_UPTO:-"$WP_VERSION"}

# Update package version.
# sed -i "s/\"version\": \"$CURRENT_VERSION\"/\"version\": \"$NEW_VERSION\"/g" package.json #for (Linux)
 sed -i '' "s/\"version\": \"$CURRENT_VERSION\"/\"version\": \"$NEW_VERSION\"/g" package.json

# Update tested upto values.
# sed -i "s/\"testedUpTo\": \"$CURRENT_TESTED_UPTO\"/\"testedUpTo\": \"$WP_VERSION\"/g" package.json #for (Linux)
 sed -i '' "s/\"testedUpTo\": \"$CURRENT_TESTED_UPTO\"/\"testedUpTo\": \"$WP_VERSION\"/g" package.json
