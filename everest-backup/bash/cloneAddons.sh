#!/bin/bash

# List of addons.
ADDONS=(
    "everest-backup-pro"
    "everest-backup-liteupload"
    "everest-backup-unlimited"
    "everest-backup-google-drive"
    "everest-backup-aws-amazon-s3"
    "everest-backup-dropbox"
    "everest-backup-pcloud"
    "everest-backup-onedrive"
    "everest-backup-backblaze"
)

cd ../

for ADDON_SLUG in ${ADDONS[@]}; do

	echo " "
	echo "Preparing to clone addon: $ADDON_SLUG"
	echo " "

	if [ ! -d "$ADDON_SLUG" ]
	then

		echo "Cloning $ADDON_SLUG"
		git clone git@github.com:everestthemes/$ADDON_SLUG.git

		if [ ! -d "$ADDON_SLUG" ]
		then

			echo "Failed to clone $ADDON_SLUG"

		else

			cd $ADDON_SLUG
			git checkout dev
			yarn install && composer install
			cd ../
			echo "Done: $ADDON_SLUG"

		fi

	else
		echo "Addon folder: $ADDON_SLUG already exists"
	fi
done
