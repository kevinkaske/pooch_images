<?php
use Phinx\Migration\AbstractMigration;

/**
 * Copy into your app's migrations folder (rename the timestamp to now), then run
 * vendor/bin/phinx migrate. One row for each photo; the file is in public/uploads/photos/,
 * and path is what pooch_images returned for it.
 */
final class CreatePhotos extends AbstractMigration
{
	public function change(): void
	{
		$this->table('photos')
			->addColumn('path', 'string', ['limit' => 255])
			->addColumn('alt_text', 'string', ['limit' => 255, 'null' => true])
			->addColumn('created_at', 'datetime')
			->create();
	}
}
