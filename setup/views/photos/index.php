<h1>Photos</h1>

<form method="post" action="<?php echo h(appUrl('/photos/create')); ?>" enctype="multipart/form-data">
	<?php echo csrfField(); ?>
	<p><label>Photos <input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp,image/gif"></label></p>
	<p><label>Description, for people who can't see them <input type="text" name="alt" maxlength="255"></label></p>
	<p><button type="submit">Upload</button></p>
</form>

<?php if(empty($view_data['photos'])){ ?>
	<p>No photos yet.</p>
<?php }else{ ?>
	<ul class="photos">
	<?php foreach($view_data['photos'] as $photo){ ?>
		<li>
			<?php //The small copy for the src; the browser picks a larger one from srcset when it needs it ?>
			<img src="<?php echo h(poochImageUrl($photo['path'], 'small')); ?>"<?php echo poochImageAttributes($photo['path'], '(min-width: 600px) 300px, 100vw'); ?>
				alt="<?php echo h((string)$photo['alt_text']); ?>" loading="lazy">
			<form method="post" action="<?php echo h(appUrl('/photos/delete/'.(int)$photo['id'])); ?>">
				<?php echo csrfField(); ?>
				<button type="submit">Delete</button>
			</form>
		</li>
	<?php } ?>
	</ul>
<?php } ?>
