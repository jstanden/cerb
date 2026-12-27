<?php
/***********************************************************************
| Cerb(tm) developed by Webgroup Media, LLC.
|-----------------------------------------------------------------------
| All source code & content (c) Copyright 2002-2026, Webgroup Media LLC
|   unless specifically noted otherwise.
|
| This source code is released under the Devblocks Public License.
| The latest version of this license can be found here:
| http://cerb.ai/license
|
| By using this software, you acknowledge having read this license
| and agree to be bound thereby.
| ______________________________________________________________________
|	http://cerb.ai	    http://webgroup.media
***********************************************************************/

class ChFilesController extends DevblocksControllerExtension {
	/*
	 * Request Overload
	 */
	function handleRequest(DevblocksHttpRequest $request) {
		$stack = $request->path; // URLS like: /files/10000/plaintext.txt
		array_shift($stack); // files
		
		// Security
		if(null == CerberusApplication::getActiveWorker()) {
			if($request->is_ajax) {
				DevblocksPlatform::dieWithHttpError(null, 401);
			} else {
				$this->redirectRequestToLogin($request);
			}
			return;
		}
		
		if('message' == reset($stack)) {
			$this->_downloadAllOnMessage($stack);
		} else {
			$this->_downloadFile($request, $stack);
		}
	}
	
	private function _downloadFile(DevblocksHttpRequest $request, array $stack) {
		$file_id = array_shift($stack); // 123
		$file_name = array_shift($stack); // plaintext.txt
		
		$is_download = isset($request->query['download']);
		$handled = false;
		
		// Security
		if(null == ($active_worker = CerberusApplication::getActiveWorker()))
			DevblocksPlatform::dieWithHttpError(DevblocksPlatform::translate('common.access_denied'), 403);
		
		if(40 == strlen($file_id))
			$file_id = DAO_Attachment::getBySha1Hash($file_id);
		
		if(empty($file_id) || empty($file_name))
			DevblocksPlatform::dieWithHttpError(DevblocksPlatform::translate('files.not_found'), 404);
		
		if(!($file = DAO_Attachment::get($file_id)))
			DevblocksPlatform::dieWithHttpError(DevblocksPlatform::translate('files.not_found'), 404);
		
		if(!$active_worker->hasPriv('core.display.actions.attachments.download'))
			DevblocksPlatform::dieWithHttpError(DevblocksPlatform::translate('common.access_denied'), 403);
		
		if(!Context_Attachment::isDownloadableByActor($file, $active_worker))
			DevblocksPlatform::dieWithHttpError(DevblocksPlatform::translate('common.access_denied'), 403);
		
		if(!($fp = DevblocksPlatform::getTempFile()))
			DevblocksPlatform::dieWithHttpError(DevblocksPlatform::translate('files.error_temp_open'), 500);
		
		if(false === $file->getFileContents($fp))
			DevblocksPlatform::dieWithHttpError(DevblocksPlatform::translate('files.error_resource_read'), 500);
		
		$file_stats = fstat($fp);
		$mime_type = DevblocksPlatform::strLower($file->mime_type);
		$size = $file_stats['size'];
		
		// (Security) Only binary media may be served in byte ranges, since a range skips the
		// plain text and HTML sanitizing below
		$rangeable_mime_types = [
			'application/pdf',
			'audio/mpeg',
			'audio/ogg',
			'audio/wav',
			'audio/x-wav',
			'image/gif',
			'image/jpeg',
			'image/png',
			'video/mp4',
			'video/mpeg',
			'video/quicktime',
		];
		
		$is_rangeable = in_array($mime_type, $rangeable_mime_types);
		
		// Set headers
		DevblocksPlatform::services()->http()
			->setHeader('Accept-Ranges', $is_rangeable ? 'bytes' : 'none')
			->setHeader('Cache-Control', 'max-age=604800') // 1 wk // , must-revalidate
			->setHeader('Expires', gmdate('D, d M Y H:i:s',time()+604800) . ' GMT') // 1 wk
			->setHeader('Pragma', 'cache')
		;
		
		if($is_download) {
			DevblocksPlatform::services()->http()
				->setHeader(
					'Content-Disposition',
					sprintf('attachment; filename="%s"', DevblocksPlatform::services()->string()->strFilename($file->name))
				)
			;
			
		} else if($is_rangeable && $size > 0) {
			$range = DevblocksPlatform::importGPC($_SERVER['HTTP_RANGE'] ?? null, 'string', null);
			
			// A single range: `bytes=from-`, `bytes=from-to` or `bytes=-suffix`
			if($range && preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $range_matches) && ('' !== $range_matches[1] || '' !== $range_matches[2])) {
				if('' === $range_matches[1]) {
					$range_from = max(0, $size - intval($range_matches[2]));
					$range_to = $size - 1;
				} else {
					$range_from = intval($range_matches[1]);
					$range_to = '' === $range_matches[2] ? $size - 1 : min(intval($range_matches[2]), $size - 1);
				}
				
				if($range_from >= $size || $range_from > $range_to) {
					header('HTTP/1.1 416 Range Not Satisfiable');
					DevblocksPlatform::services()->http()
						->setHeader('Content-Range', sprintf('bytes */%d', $size))
					;
					fclose($fp);
					return;
				}
				
				$length = ($range_to - $range_from) + 1;
				
				header('HTTP/1.1 206 Partial Content');
				
				DevblocksPlatform::services()->http()
					->setHeader('Content-Type', $mime_type)
					->setHeader('Content-Length', $length)
					->setHeader('Content-Range', sprintf('bytes %d-%d/%d', $range_from, $range_to, $size))
				;
				
				flush();
				
				$remaining = $length;
				$block_size = 8192;
				
				fseek($fp, $range_from);
				
				while(true) {
					$read_size = min($remaining, $block_size);
					
					if($read_size <= 0)
						break;
					
					echo fread($fp, $read_size);
					$remaining -= $read_size;
					flush();
				}
				
				fclose($fp);
				return;
			}
		}
		
		switch($mime_type) {
			case 'application/pdf':
			case 'audio/mpeg':
			case 'audio/ogg':
			case 'audio/wav':
			case 'audio/x-wav':
			case 'image/gif':
			case 'image/jpeg':
			case 'image/png':
			case 'video/mp4':
			case 'video/mpeg':
			case 'video/quicktime':
				break;
			
			case 'application/json':
			case 'application/pgp-signature':
			case 'application/xml':
			case 'image/svg+xml':
			case 'message/feedback-report':
			case 'message/rfc822':
			case 'multipart/encrypted':
			case 'multipart/signed':
			case 'text/css':
			case 'text/csv':
			case 'text/javascript':
			case 'text/plain':
			case 'text/xml':
				// Render to the browser as text
				$mime_type = 'text/plain';
				break;
			
			case 'application/xhtml+xml':
			case 'text/html':
				// If we're downloading the HTML, just pass the raw bytes
				if($is_download) {
					DevblocksPlatform::services()->http()
						->setHeader('Content-Length', $file_stats['size'])
						->setHeader('Content-Type', 'text/plain; charset=' . LANG_CHARSET_CODE)
					;
					fpassthru($fp);
					
				// If we're displaying the HTML inline, tidy and purify it first
				} else {
					DevblocksPlatform::services()->http()
						->setHeader('Content-Type', 'text/html; charset=' . LANG_CHARSET_CODE)
					;
					
					// If the 'tidy' extension exists, and the file size is less than 5MB
					if(extension_loaded('tidy') && $file_stats['size'] < 5120000) {
						$tidy = new tidy();
						
						$config = array (
							'bare' => true,
							'clean' => true,
							'drop-proprietary-attributes' => true,
							'indent' => false,
							'output-xhtml' => false,
							'output-html' => true,
							'wrap' => 0,
						);
						
						// If we're not stripping Microsoft Office formatting
						if(DevblocksPlatform::getPluginSetting('cerberusweb.core', CerberusSettings::HTML_NO_STRIP_MICROSOFT, CerberusSettingsDefaults::HTML_NO_STRIP_MICROSOFT)) {
							unset($config['bare']);
							unset($config['drop-proprietary-attributes']);
						}
						
						if(null != ($fp_filename = DevblocksPlatform::getTempFileInfo($fp))) {
							file_put_contents($fp_filename, $tidy->repairFile($fp_filename, $config, DB_CHARSET_CODE));
							fseek($fp, 0);
						}
					}
					
					$filter = new Cerb_HTMLPurifier_URIFilter_Email(false);
					$clean_html = DevblocksPlatform::purifyHTML($fp, true, true, [$filter]);
					
					DevblocksPlatform::services()->http()
						->setHeader('Content-Length', strlen($clean_html))
					;
					echo $clean_html;
				}
				
				$handled = true;
				fclose($fp);
				break;
			
			default:
				$mime_type = 'application/octet-stream';
				break;
		}
		
		if(!$handled) {
			DevblocksPlatform::services()->http()
				->setHeader('Content-Type', $mime_type)
				->setHeader('Content-Length', intval($file_stats['size']))
			;
			fpassthru($fp);
			fclose($fp);
		}
		exit;		
	}
	
	/**
	 * Attachment names come from email senders, so a ZIP entry is always a plain, unique file name with no
	 * directories. Identical names would otherwise replace each other in the archive.
	 */
	private function _getZipEntryName(Model_Attachment $attachment, array &$entry_names) : string {
		$name = DevblocksPlatform::services()->string()->strFilename(strval($attachment->name));
		$name = trim($name, ". \t");

		if('' === $name)
			$name = sprintf('attachment-%d', $attachment->id);

		$unique_name = $name;

		for($n = 2; isset($entry_names[DevblocksPlatform::strLower($unique_name)]); $n++) {
			$ext = pathinfo($name, PATHINFO_EXTENSION);
			$base = '' !== $ext ? substr($name, 0, -(strlen($ext) + 1)) : $name;
			$unique_name = sprintf('%s (%d)%s', $base, $n, '' !== $ext ? ('.' . $ext) : '');
		}

		$entry_names[DevblocksPlatform::strLower($unique_name)] = true;

		return $unique_name;
	}

	private function _downloadAllOnMessage(array $stack) {
		array_shift($stack); // message
		
		$message_id = array_shift($stack); // 123
		
		$message = null;
		
		if(!extension_loaded('zip') || !class_exists('ZipArchive'))
			DevblocksPlatform::dieWithHttpError('The `zip` PHP extension is required.');
		
		if(!($active_worker = CerberusApplication::getActiveWorker()))
			DevblocksPlatform::dieWithHttpError(DevblocksPlatform::translate('common.access_denied'), 403);
		
		if(!$message_id || !($message = DAO_Message::get($message_id)))
			DevblocksPlatform::dieWithHttpError(DevblocksPlatform::translate('error.core.record.not_found'), 404);
		
		if(!($ticket = DAO_Ticket::getTicketByMessageId($message_id)))
			DevblocksPlatform::dieWithHttpError(DevblocksPlatform::translate('error.core.record.not_found'), 404);
		
		if(!Context_Ticket::isReadableByActor($ticket, $active_worker))
			DevblocksPlatform::dieWithHttpError(DevblocksPlatform::translate('common.access_denied'), 403);
		
		if(!$active_worker->hasPriv('core.display.actions.attachments.download'))
			DevblocksPlatform::dieWithHttpError(DevblocksPlatform::translate('common.access_denied'), 403);
		
		$attachments = [];
		
		// Attachments on messages
		$attachments += DAO_Attachment::getByContextIds(CerberusContexts::CONTEXT_MESSAGE, $message->id);
		
		if(!$attachments)
			return true;
		
		$zip_filename = tempnam(APP_TEMP_PATH, 'tmp');
		
		$download_filename = sprintf("ticket-%s--%d-attachments.zip",
			DevblocksPlatform::strAlphaNum($ticket->mask, '-_'),
			$message->id
		);
		
		$zip = new ZipArchive();
		$zip->open($zip_filename, ZipArchive::OVERWRITE);

		$entry_names = [];

		foreach($attachments as $attachment) {
			if(!($fp = DevblocksPlatform::getTempFile()))
				continue;

			if(!($attachment->getFileContents($fp)))
				continue;

			$fp_filename = DevblocksPlatform::getTempFileInfo($fp);

			$zip->addFile($fp_filename, $this->_getZipEntryName($attachment, $entry_names));
			
			fclose($fp);
		}
		
		if(false === $zip->close()) {
			DevblocksPlatform::logError('Error creating ZIP: ' . $zip->getStatusString());
			@unlink($zip_filename);
			DevblocksPlatform::dieWithHttpError(null, 500);
		}
		
		$zip_fp = fopen($zip_filename, 'rb');
		$file_stats = fstat($zip_fp);
		
		// Set headers
		DevblocksPlatform::services()->http()
			->setHeader('Accept-Ranges', 'bytes')
			->setHeader('Content-Length', $file_stats['size'])
			->setHeader('Content-Type', 'application/zip')
			->setHeader('Content-Disposition', 'attachment; filename=' . $download_filename)
			->setHeader('Expires', 'Mon, 26 Nov 1979 00:00:00 GMT')
			->setHeader('Last-Modified', gmdate("D, d M Y H:i:s") . ' GMT')
		;
		fpassthru($zip_fp);
		fclose($zip_fp);
		
		@unlink($zip_filename);
		
		return true;		
	}
};
