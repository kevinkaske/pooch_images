<?php
//A photo gallery, as an example of kevinkaske/pooch_images. Copy to
//controllers/photos_controller.php, the migration in setup/ to migrations/ and the view to
//views/photos/index.php. Add your own sign-in check before letting people upload.
class PhotosController extends ApplicationController{
	use PoochImages\HasImages;

	//Actions that change data only answer POST, and need the CSRF token
	public $post_only_actions = array('create', 'delete');

	//GET /photos
	function index(){
		$this->values['photos'] = $this->db->orderBy('id', 'desc')->get('photos');
	}

	//POST /photos/create (photos[], alt): saves up to 10 photos at once
	function create(){
		try{
			$paths = $this->images()->saveAll($_FILES['photos'] ?? null, 'photos', 10);
		}catch(PoochImages\Refused $e){
			//The message is written for the person uploading
			flash('error', $e->getMessage());
			$this->redirect('/photos');
			return;
		}
		if(count($paths) === 0){
			flash('error', 'Choose a photo to upload.');
			$this->redirect('/photos');
			return;
		}
		$alt = trim(preg_replace('/[\x00-\x1f\x7f]/', '', (string)($_POST['alt'] ?? '')));
		//All the rows or none. Without its row a photo could never be shown or deleted, so if
		//the database refuses one, the files are deleted too.
		try{
			$this->transaction(function($db) use ($paths, $alt){
				foreach($paths as $path){
					$added = $db->insert('photos', array(
						'path' => $path,
						'alt_text' => $alt === '' ? null : mb_substr($alt, 0, 255),
						'created_at' => gmdate('Y-m-d H:i:s'),
					));
					if(!$added){
						throw new RuntimeException('Could not add the photo: '.$db->getLastError());
					}
				}
			});
		}catch(Throwable $e){
			foreach($paths as $path){
				$this->images()->delete($path);
			}
			throw $e;
		}
		flash('notice', count($paths) === 1 ? 'Photo added.' : count($paths).' photos added.');
		$this->redirect('/photos');
	}

	//POST /photos/delete/ID
	function delete(){
		$photo = $this->db->where('id', (int)$this->id)->getOne('photos');
		if(!$photo){
			$this->notFound();
			return;
		}
		$this->db->where('id', $photo['id'])->delete('photos');
		$this->images()->delete($photo['path']);
		flash('notice', 'Photo deleted.');
		$this->redirect('/photos');
	}
}
