<?php /** @noinspection PhpUnused */
class UmScAccountController extends Extension_UmScController {
	function isVisible() {
		$umsession = ChPortalHelper::getSession();
		$active_contact = $umsession->getActiveContact();
		return !empty($active_contact);
	}
	
	function invoke(string $action, ?DevblocksHttpRequest $request=null) {
		switch($action) {
			case 'doDelete':
				return $this->_portalAction_doDelete();
			case 'doEmailAdd':
				return $this->_portalAction_doEmailAdd();
			case 'doEmailConfirm':
				return $this->_portalAction_doEmailConfirm();
			case 'doEmailUpdate':
				return $this->_portalAction_doEmailUpdate();
			case 'doPasswordUpdate':
				return $this->_portalAction_doPasswordUpdate();
			case 'doProfileUpdate':
				return $this->_portalAction_doProfileUpdate();
		}
		return false;
	}
	
	function renderSidebar(DevblocksHttpResponse $response) {
		$tpl = DevblocksPlatform::services()->templateSandbox();
		
		$tpl->display("devblocks:cerberusweb.support_center:portal_".ChPortalHelper::getCode() . ":support_center/account/sidebar_menu.tpl");
	}
	
	function writeResponse(DevblocksHttpResponse $response) {
		$tpl = DevblocksPlatform::services()->templateSandbox();
		$path = $response->path;
		
		@array_shift($path); // account
		
		// Scope
		$umsession = ChPortalHelper::getSession();
		$active_contact = $umsession->getActiveContact(); /* @var $active_contact Model_Contact */
		
		@$module = array_shift($path);
		
		switch($module) {
			case 'password':
				$tpl->display("devblocks:cerberusweb.support_center:portal_".ChPortalHelper::getCode() . ":support_center/account/password/index.tpl");
				break;
				
			case 'delete':
				$tpl->display("devblocks:cerberusweb.support_center:portal_".ChPortalHelper::getCode() . ":support_center/account/delete/index.tpl");
				break;
				
			default:
			case 'profile':
				// Show fields
				if(null != ($show_fields = DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), 'account.fields', null))) {
					$tpl->assign('show_fields', @json_decode($show_fields, true));
				}
				
				// Avatar
				if(false != ($avatar = DAO_ContextAvatar::getByContext(CerberusContexts::CONTEXT_CONTACT, $active_contact->id))) {
					$imagedata = 'data:' . $avatar->content_type . ';base64,' . base64_encode(Storage_ContextAvatar::get($avatar));
					$tpl->assign('imagedata', $imagedata);
				}
				
				$tpl->display("devblocks:cerberusweb.support_center:portal_".ChPortalHelper::getCode() . ":support_center/account/profile/index.tpl");
				break;
				
			case 'email':
				@$id = array_shift($path);
				
				if('confirm' == $id) {
					$email = DevblocksPlatform::importGPC($_POST['email'] ?? null, 'string','');
					$confirm = DevblocksPlatform::importGPC($_POST['confirm'] ?? null, 'string','');
					
					if(empty($email))
						$email = $umsession->getProperty('account.email.add', '');
					
					$tpl->assign('email', $email);
					$tpl->assign('confirm', $confirm);
					
					$tpl->display("devblocks:cerberusweb.support_center:portal_".ChPortalHelper::getCode() . ":support_center/account/email/confirm.tpl");
				
				// Security check
				} elseif(empty($id) || null == ($address = DAO_Address::lookupAddress(urldecode(str_replace(array('_at_','_dot_'),array('%40','.'),$id)), false)) || $address->contact_id != $active_contact->id) {
					$addresses = $active_contact->getEmails();
					$tpl->assign('addresses', $addresses);
					
					$tpl->display("devblocks:cerberusweb.support_center:portal_".ChPortalHelper::getCode() . ":support_center/account/email/index.tpl");
					
				// Display all emails
				} else {
					// Addy
					$tpl->assign('address',$address);
			
					$address_fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_ADDRESS, true, true);
					$tpl->assign('address_custom_fields', $address_fields);
			
					if(null != ($address_field_values = DAO_CustomFieldValue::getValuesByContextIds(CerberusContexts::CONTEXT_ADDRESS, $address->id))
						&& is_array($address_field_values))
						$tpl->assign('address_custom_field_values', array_shift($address_field_values));
					
					// Org
					if(!empty($address->contact_org_id) && null != ($org = DAO_ContactOrg::get($address->contact_org_id))) {
						$tpl->assign('org',$org);
						
						$org_fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_ORG, true, true);
						$tpl->assign('org_custom_fields', $org_fields);
						
						if(null != ($org_field_values = DAO_CustomFieldValue::getValuesByContextIds(CerberusContexts::CONTEXT_ORG, $org->id))
							&& is_array($org_field_values))
							$tpl->assign('org_custom_field_values', array_shift($org_field_values));
					}
					
					// Worker fields need the worker list, which sandboxed templates can't look up themselves
					$custom_fields = array_merge($address_fields, $org_fields ?? []);
					
					if(array_filter($custom_fields, fn($field) => $field->type == Model_CustomField::TYPE_WORKER))
						$tpl->assign('workers', DAO_Worker::getAllActive());
					
					// Show fields
					if(null != ($show_fields = DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), 'account.fields', null))) {
						$tpl->assign('show_fields', @json_decode($show_fields, true));
					}
					
					$tpl->display("devblocks:cerberusweb.support_center:portal_".ChPortalHelper::getCode() . ":support_center/account/email/display.tpl");
				}
				
				break;
		}
	}
	
	private function _portalAction_doProfileUpdate() {
		$umsession = ChPortalHelper::getSession();
		$active_contact = $umsession->getActiveContact();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		if(null == $active_contact)
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		if(null != ($show_fields = DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), 'account.fields', '[]')))
			@$show_fields = json_decode($show_fields, true);
		
		$fields = [];
		
		// First name
		if(isset($show_fields['contact_first_name']) && $show_fields['contact_first_name'] == 2) {
			$first_name = DevblocksPlatform::importGPC($_POST['first_name'] ?? null, 'string','');
			$fields[DAO_Contact::FIRST_NAME] = $first_name;
		}
		
		// Last name
		if(isset($show_fields['contact_last_name']) && $show_fields['contact_last_name'] == 2) {
			$last_name = DevblocksPlatform::importGPC($_POST['last_name'] ?? null, 'string','');
			$fields[DAO_Contact::LAST_NAME] = $last_name;
		}
		
		// Title
		if(isset($show_fields['contact_title']) && $show_fields['contact_title'] == 2) {
			$title = DevblocksPlatform::importGPC($_POST['title'] ?? null, 'string','');
			$fields[DAO_Contact::TITLE] = $title;
		}
		
		// Username
		if(isset($show_fields['contact_username']) && $show_fields['contact_username'] == 2) {
			$username = DevblocksPlatform::importGPC($_POST['username'] ?? null, 'string','');
			$fields[DAO_Contact::USERNAME] = $username;
		}
		
		// Gender
		if(isset($show_fields['contact_gender']) && $show_fields['contact_gender'] == 2) {
			$gender = DevblocksPlatform::importGPC($_POST['gender'] ?? null, 'string','');
			if(!in_array($gender, array('M','F')))
				$gender = '';
			
			$fields[DAO_Contact::GENDER] = $gender;
		}
		
		// Location
		if(isset($show_fields['contact_location']) && $show_fields['contact_location'] == 2) {
			$location = DevblocksPlatform::importGPC($_POST['location'] ?? null, 'string','');
			$fields[DAO_Contact::LOCATION] = $location;
		}
		
		// DOB
		if(isset($show_fields['contact_dob']) && $show_fields['contact_dob'] == 2) {
			$dob = DevblocksPlatform::importGPC($_POST['dob'] ?? null, 'string','');
			
			$dob_ts = null;
			
			if(!empty($dob) && false == ($dob_ts = strtotime($dob . ' 00:00 GMT')))
				$dob_ts = null;
		
			$fields[DAO_Contact::DOB] = (null == $dob_ts) ? null : gmdate('Y-m-d', $dob_ts);
		}
		
		// Phone
		if(isset($show_fields['contact_phone']) && $show_fields['contact_phone'] == 2) {
			$phone = DevblocksPlatform::importGPC($_POST['phone'] ?? null, 'string','');
			$fields[DAO_Contact::PHONE] = $phone;
		}
		
		// Mobile
		if(isset($show_fields['contact_mobile']) && $show_fields['contact_mobile'] == 2) {
			$mobile = DevblocksPlatform::importGPC($_POST['mobile'] ?? null, 'string','');
			$fields[DAO_Contact::MOBILE] = $mobile;
		}
		
		// Change the primary email if requested, but verify ownership
		$primary_email_id = DevblocksPlatform::importGPC($_POST['primary_email_id'] ?? null, 'integer',0);
		if($primary_email_id && $primary_email_id != $active_contact->primary_email_id) {
			if(false != ($address = DAO_Address::get($primary_email_id)) && $address->contact_id == $active_contact->id) {
				$fields[DAO_Contact::PRIMARY_EMAIL_ID] = $primary_email_id;
			}
		}
		
		// Photo
		// [TODO] Do this as Ajax with a save button?
		if(isset($show_fields['contact_photo']) && $show_fields['contact_photo'] == 2) {
			$image_data = DevblocksPlatform::importGPC($_POST['imagedata'] ?? null, 'string','');
			DAO_ContextAvatar::upsertWithImage(CerberusContexts::CONTEXT_CONTACT, $active_contact->id, $image_data);
		}
		
		if(!empty($fields)) {
			DAO_Contact::update($active_contact->id, $fields);
			
			// Update session
			$umsession->login(DAO_Contact::get($active_contact->id));
		}
	}
	
	private function _portalAction_doEmailUpdate() {
		$tpl = DevblocksPlatform::services()->templateSandbox();
		$umsession = ChPortalHelper::getSession();
		$active_contact = $umsession->getActiveContact();
		
		if(null == $active_contact)
			DevblocksPlatform::dieWithHttpError(null, 403);
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		$action = DevblocksPlatform::importGPC($_POST['action'] ?? null, 'string','');
		$id = DevblocksPlatform::importGPC($_POST['id'] ?? null, 'integer',0);
		
		if(!$id)
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		if(false == ($address = DAO_Address::get($id)))
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		// Verify the address belongs to the active contact
		if($address->contact_id != $active_contact->id)
			DevblocksPlatform::dieWithHttpError(null, 404);
		
		switch($action) {
			case 'remove':
				// Can't remove primary email
				if($active_contact->primary_email_id != $address->id)
					DAO_Address::update($address->id, array(
						DAO_Address::CONTACT_ID => 0,
					));
				break;
				
			default:
				// Compare editable fields
				if(null != ($show_fields = DAO_CommunityToolProperty::get(ChPortalHelper::getCode(), 'account.fields', null)))
					@$show_fields = json_decode($show_fields, true);
				
				if(!empty($address)) {
					$contact_fields = array();
					$contact_customfields = array();
					$addy_fields = array();
					$addy_customfields = array();
					$org_fields = array();
					$org_customfields = array();
					
					if(isset($_POST['is_primary']) && !empty($_POST['is_primary'])) {
						$contact_fields[DAO_Contact::PRIMARY_EMAIL_ID] = $address->id;
						// [TODO] This could be done better
						$active_contact->primary_email_id = $address->id;
						$umsession->login($active_contact);
					}
					
					if(is_array($show_fields))
					foreach($show_fields as $field_name => $visibility) {
						if(2 != $visibility)
							continue;
						
						@$val = DevblocksPlatform::importGPC($_POST[$field_name],'string','');
							
						// Handle specific fields
						switch($field_name) {
							// Orgs
							case 'org_name':
								if(!empty($val))
									$org_fields[DAO_ContactOrg::NAME] = $val;
								break;
							case 'org_street':
								$org_fields[DAO_ContactOrg::STREET] = $val;
								break;
							case 'org_city':
								$org_fields[DAO_ContactOrg::CITY] = $val;
								break;
							case 'org_province':
								$org_fields[DAO_ContactOrg::PROVINCE] = $val;
								break;
							case 'org_postal':
								$org_fields[DAO_ContactOrg::POSTAL] = $val;
								break;
							case 'org_country':
								$org_fields[DAO_ContactOrg::COUNTRY] = $val;
								break;
							case 'org_phone':
								$org_fields[DAO_ContactOrg::PHONE] = $val;
								break;
							case 'org_website':
								$org_fields[DAO_ContactOrg::WEBSITE] = $val;
								break;
								
							// Custom fields
							default:
								// Handle array posts
								if(isset($_POST[$field_name]) && is_array($_POST[$field_name])) {
									$val = array();
									foreach(array_keys($_POST[$field_name]) as $idx)
										$val[] = DevblocksPlatform::importGPC($_POST[$field_name][$idx], 'string', '');
								}
								
								// Address
								if('addy_custom_'==substr($field_name,0,12)) {
									$field_id = intval(substr($field_name,12));
									$addy_customfields[$field_id] = $val;
									
								// Org
								} elseif('org_custom_'==substr($field_name,0,11)) {
									$field_id = intval(substr($field_name,11));
									$org_customfields[$field_id] = $val;
								}
								break;
						}
					}
					
					// Contact
					if(!empty($contact_fields))
						DAO_Contact::update($active_contact->id, $contact_fields);
					if(!empty($contact_customfields))
						DAO_CustomFieldValue::formatAndSetFieldValues(CerberusContexts::CONTEXT_CONTACT, $active_contact->id, $contact_customfields, true, false, false);
						
					// Addy
					if(!empty($addy_fields))
						DAO_Address::update($address->id, $addy_fields);
					if(!empty($addy_customfields))
						DAO_CustomFieldValue::formatAndSetFieldValues(CerberusContexts::CONTEXT_ADDRESS, $address->id, $addy_customfields, true, false, false);
					
					// Org
					if(!empty($org_fields) && !empty($address->contact_org_id))
						DAO_ContactOrg::update([$address->contact_org_id], $org_fields);
					if(!empty($org_customfields) && !empty($address->contact_org_id))
						DAO_CustomFieldValue::formatAndSetFieldValues(CerberusContexts::CONTEXT_ORG, $address->contact_org_id, $org_customfields, true, false, false);
				}
				
				$tpl->assign('account_success', true);
				break;
		}
				
		DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'account','email')));
	}
	
	private function _portalAction_doPasswordUpdate() {
		$umsession = ChPortalHelper::getSession();
		$active_contact = $umsession->getActiveContact(); /* @var $active_contact Model_Contact */
		
		$tpl = DevblocksPlatform::services()->templateSandbox();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		$current_password = DevblocksPlatform::importGPC($_POST['current_password'] ?? null, 'string','');
		$change_password = DevblocksPlatform::importGPC($_POST['change_password'] ?? null, 'string','');
		$verify_password = DevblocksPlatform::importGPC($_POST['verify_password'] ?? null, 'string','');

		try {
			if(empty($active_contact) || empty($active_contact->id))
				throw new Exception_DevblocksValidationError("Your session has expired.");
			
			if(!$current_password)
				throw new Exception_DevblocksValidationError("You must enter your current password.");
			
			if(!DAO_Contact::verifyPassword($active_contact, $current_password))
				throw new Exception_DevblocksValidationError("Incorrect password.");
			
			if(!$change_password || !$verify_password)
				throw new Exception_DevblocksValidationError("Your password cannot be blank.");
			
			if(0 != strcmp($change_password, $verify_password))
				throw new Exception_DevblocksValidationError("Your passwords do not match.");
			
			if(strlen($change_password) < 8)
				throw new Exception_DevblocksValidationError("Your password must be at least 8 characters.");
			
			// Change password?
			$fields = DAO_Contact::getPasswordFields($change_password);
			DAO_Contact::update($active_contact->id, $fields);
			
			// Update the new password
			$active_contact->auth_password = $fields[DAO_Contact::AUTH_PASSWORD];
			$active_contact->auth_salt = '';
			$active_contact->auth_method = DAO_Contact::AUTH_METHOD_PASSWORD_HASH;
			$umsession->login($active_contact);
			
			$tpl->assign('success', true);
			
		} catch(Exception_DevblocksValidationError $e) {
			$tpl = DevblocksPlatform::services()->templateSandbox();
			$tpl->assign('error', $e->getMessage());
			
		} catch(Throwable) {
			$tpl = DevblocksPlatform::services()->templateSandbox();
			$tpl->assign('error', 'An unexpected error occurred.');
		}
		
		DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'account','password')));
	}
	
	private function _portalAction_doEmailAdd() {
		$umsession = ChPortalHelper::getSession();
		$active_contact = $umsession->getActiveContact();
		$tpl = DevblocksPlatform::services()->templateSandbox();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		try {
			if(null == $active_contact)
				throw new Exception("Your session has expired.");
	
			$add_email = DevblocksPlatform::importGPC($_POST['add_email'] ?? null,'string','');
			
			// Validate: exactly one address
			$invalid_addresses = [];
			$addresses_parsed = CerberusMail::parseRfcAddresses($add_email, false, $invalid_addresses);
			
			if(!is_array($addresses_parsed) || 1 != count($addresses_parsed) || $invalid_addresses)
				throw new Exception("The email address you provided is invalid.");
			
			$address_parsed = reset($addresses_parsed);
			
			if(!is_array($address_parsed) || !($address_parsed['email'] ?? null) || !($address_parsed['host'] ?? null))
				throw new Exception("The email address you provided is invalid.");
			
			// Only the normalized address is checked, stored, and mailed
			$add_email = DevblocksPlatform::strLower($address_parsed['email']);
	
			// Is this address already assigned
			if(null != ($address = DAO_Address::lookupAddress($add_email, false))) {
				if(!empty($address->contact_id))
					throw new Exception("The email address you provided is already assigned to an account.");
				
				// [TODO] Or awaiting confirmation
				
				if($address->is_banned)
					throw new Exception("The email address you provided is not available.");
			}
			
			// Retire any prior code for this address so it can't shadow the one we're about to send
			$past_confirmation = DAO_ConfirmationCode::getByMeta('support_center.email.confirm', [
				'contact_id' => intval($active_contact->id),
				'email' => $add_email,
			]);
			
			if($past_confirmation) {
				// Don't create (and mail) a new code while one is pending, like registration and recovery
				if(!$past_confirmation->isExpired())
					throw new Exception("A confirmation code was already sent to this email address. Please try again later.");
				
				DAO_ConfirmationCode::delete($past_confirmation->id);
			}
			
			// If available, send confirmation email w/ link
			$fields = array(
				DAO_ConfirmationCode::CONFIRMATION_CODE => CerberusApplication::generatePassword(8),
				DAO_ConfirmationCode::NAMESPACE_KEY => 'support_center.email.confirm',
				DAO_ConfirmationCode::META_JSON => json_encode(array(
					'contact_id' => intval($active_contact->id),
					'email' => $add_email,
				)),
				DAO_ConfirmationCode::CREATED => time(),
			);
			DAO_ConfirmationCode::create($fields);

			$umsession->setProperty('account.email.add', $add_email);
			
			// Quick send
			$msg = sprintf(
				"Confirmation code: %s",
				urlencode($fields[DAO_ConfirmationCode::CONFIRMATION_CODE])
			);
			CerberusMail::quickSend($add_email,"Please confirm your email address", $msg, is_sensitive: true);
			
		} catch (Exception $e) {
			$tpl->assign('error', $e->getMessage());

			DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'account','email')));
			return;
		}
		
		DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'account','email','confirm')));
	}
	
	private function _portalAction_doEmailConfirm() {
		$umsession = ChPortalHelper::getSession();
		$active_contact = $umsession->getActiveContact();
		
		$email = DevblocksPlatform::strLower(trim(DevblocksPlatform::importGPC($_POST['email'] ?? null, 'string','')));
		$confirm = DevblocksPlatform::importGPC($_POST['confirm'] ?? null, 'string','');

		try {
			if(null == $active_contact)
				throw new Exception("Your session has expired.");
			
			// Lookup the code by contact and address, not by what was typed, so a wrong guess counts against it
			$code = DAO_ConfirmationCode::getByMeta('support_center.email.confirm', [
				'contact_id' => intval($active_contact->id),
				'email' => $email,
			]);
			
			if(!$code)
				throw new Exception("Your confirmation code is invalid.");
			
			if($code->isExpired())
				throw new Exception("Your confirmation code has expired. Please request a new one.");
			
			// The code stands until it expires, so the lock has to gate redemption; deleting it here
			// would clear the pending-request throttle and hand out a fresh code on demand
			if($code->failed_attempts >= DAO_ConfirmationCode::MAX_FAILED_ATTEMPTS)
				throw new Exception("Too many incorrect attempts. Please wait a few minutes and request a new confirmation code.");
			
			// Compare code
			if(!hash_equals($code->confirmation_code, DevblocksPlatform::strUpper(trim($confirm)))) {
				DAO_ConfirmationCode::recordFailedAttempt($code->id);
				throw new Exception("Your confirmation code is invalid.");
			}
			
			// Resolve the address only once the code is confirmed, so a wrong guess can't create one
			if(null == ($address = DAO_Address::lookupAddress($code->meta['email'], true)))
				throw new Exception("Your email address could not be registered.");
			
			// The resolved address must be exactly the one the code was sent to
			if(0 != strcasecmp($address->email, $code->meta['email'] ?? '') || 0 != strcasecmp($address->email, $email))
				throw new Exception("Your email address could not be registered.");
			
			// The address may have been claimed or banned since the code was sent
			if($address->contact_id || $address->is_banned)
				throw new Exception("The email address you provided is not available.");
				
			// Pass + associate
			DAO_ConfirmationCode::delete($code->id);
			DAO_Address::update($address->id,array(
				DAO_Address::CONTACT_ID => $active_contact->id,
			));
			
			$address_uri = urlencode(str_replace(array('@','.'),array('_at_','_dot_'),$address->email));
			
			DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'account','email',$address_uri)));
			return;
			
		} catch(Exception $e) {
			$tpl = DevblocksPlatform::services()->templateSandbox();
			$tpl->assign('error', $e->getMessage());

			DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'account','email','confirm')));
			return;
		}
	}
	
	private function _portalAction_doDelete() {
		$umsession = ChPortalHelper::getSession();
		$active_contact = $umsession->getActiveContact();
		$tpl = DevblocksPlatform::services()->templateSandbox();
		$url_writer = DevblocksPlatform::services()->url();
		
		if('POST' != DevblocksPlatform::getHttpMethod())
			DevblocksPlatform::dieWithHttpError(null, 405);
		
		$captcha = DevblocksPlatform::importGPC($_POST['captcha'] ?? null, 'string', '');
		
		try {
			// Load the contact account
			if(null == $active_contact)
				throw new Exception("Your session has expired.");
				
			// Compare the CAPTCHA (one attempt per image)
			$compare_captcha = $umsession->getProperty(UmScApp::SESSION_CAPTCHA, '');
			$umsession->setProperty(UmScApp::SESSION_CAPTCHA, null);

			if(!$compare_captcha || !$captcha || 0 != strcasecmp($captcha, $compare_captcha))
				throw new Exception("Your text did not match the image.");
				
			// Delete the contact account
			DAO_Contact::delete($active_contact->id);
			unset($active_contact);
				
			// Clear the session
			$umsession->destroy();
			
			// Response
			DevblocksPlatform::redirectURL($url_writer->write('', true));
			
		} catch(Exception $e) {
			$tpl->assign('error', $e->getMessage());
		}
		
		DevblocksPlatform::setHttpResponse(new DevblocksHttpResponse(array('portal',ChPortalHelper::getCode(),'account','delete')));
	}
	
	function configure(Model_CommunityTool $portal) {
		$tpl = DevblocksPlatform::services()->template();
		$tpl->assign('portal', $portal);

		if(null != ($show_fields = DAO_CommunityToolProperty::get($portal->code, 'account.fields', null))) {
			$tpl->assign('show_fields', @json_decode($show_fields, true));
		}
		
		$address_fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_ADDRESS, true, true);
		$tpl->assign('address_custom_fields', $address_fields);

		$org_fields = DAO_CustomField::getByContext(CerberusContexts::CONTEXT_ORG, true, true);
		$tpl->assign('org_custom_fields', $org_fields);
		
		$types = Model_CustomField::getTypes();
		$tpl->assign('field_types', $types);
		
		$tpl->display("devblocks:cerberusweb.support_center::portal/sc/profile/tabs/configuration/account.tpl");
	}
	
	function saveConfiguration(Model_CommunityTool $portal) {
		$aFields = DevblocksPlatform::importGPC($_POST['fields'] ?? null, 'array', []);
		$aFieldsVisible = DevblocksPlatform::importGPC($_POST['fields_visible'] ?? null, 'array', []);

		$fields = [];
		
		if(is_array($aFields))
		foreach($aFields as $idx => $field) {
			$mode = $aFieldsVisible[$idx];
			if(!is_null($mode))
				$fields[$field] = intval($mode);
		}
		
		DAO_CommunityToolProperty::set($portal->code, 'account.fields', json_encode($fields));
	}
}