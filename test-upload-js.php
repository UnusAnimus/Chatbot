<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<title>JavaScript Upload Debug</title>
	<style>
		body { font-family: Arial; max-width: 900px; margin: 50px auto; padding: 20px; }
		.box { border: 1px solid #ddd; padding: 15px; margin: 15px 0; border-radius: 5px; background: #f9f9f9; }
		button { padding: 10px 20px; background: #0073aa; color: white; border: none; border-radius: 5px; cursor: pointer; }
		#log { background: #000; color: #0f0; padding: 15px; border-radius: 5px; font-family: monospace; font-size: 12px; max-height: 400px; overflow-y: auto; }
		.success { color: green; font-weight: bold; }
		.error { color: red; font-weight: bold; }
		input[type=file] { margin: 10px 0; display: block; }
		#progress { width: 100%; height: 30px; background: #f0f0f0; border-radius: 5px; margin: 10px 0; display: none; }
		#progress-bar { height: 100%; background: #0073aa; border-radius: 5px; width: 0%; transition: width 0.3s; line-height: 30px; color: white; text-align: center; }
	</style>
</head>
<body>
	<h1>🐛 JavaScript Upload Test</h1>
	
	<div class="box">
		<h2>Test Upload (Simulates Admin Interface)</h2>
		
		<form id="upload-form">
			<label>
				<strong>Select File:</strong><br>
				<input type="file" id="file-input" accept=".pdf,.txt,.docx" required>
			</label>
			
			<label>
				<strong>Bot Type:</strong><br>
				<select id="bot-type">
					<option value="advisor">Advisor (Members)</option>
					<option value="faq">FAQ (Public)</option>
				</select>
			</label>
			
			<label>
				<strong>Visibility:</strong><br>
				<select id="visibility">
					<option value="members">Nur Mitglieder</option>
					<option value="public">Öffentlich</option>
				</select>
			</label>
			
			<br><br>
			<button type="submit" id="upload-btn">📤 Upload Now</button>
		</form>
		
		<div id="progress">
			<div id="progress-bar">0%</div>
		</div>
	</div>
	
	<div class="box">
		<h2>Console Log</h2>
		<div id="log"></div>
	</div>
	
	<script>
		// Custom logging
		const logDiv = document.getElementById('log');
		
		function log(msg, type = 'info') {
			const timestamp = new Date().toLocaleTimeString();
			const color = type === 'error' ? '#f00' : type === 'success' ? '#0f0' : '#0ff';
			logDiv.innerHTML += `<div style="color: ${color}">[${timestamp}] ${msg}</div>`;
			logDiv.scrollTop = logDiv.scrollHeight;
		}
		
		// Override console methods
		const originalLog = console.log;
		const originalError = console.error;
		
		console.log = function(...args) {
			log(args.join(' '), 'info');
			originalLog.apply(console, args);
		};
		
		console.error = function(...args) {
			log('ERROR: ' + args.join(' '), 'error');
			originalError.apply(console, args);
		};
		
		// Get WordPress config
		const restUrl = '<?php echo rest_url(); ?>';
		const nonce = '<?php echo wp_create_nonce('wp_rest'); ?>';
		
		log('REST URL: ' + restUrl);
		log('Nonce: ' + nonce);
		log('Upload endpoint: ' + restUrl + 'dual-chatbot/v1/upload');
		
		// Handle form submit
		document.getElementById('upload-form').addEventListener('submit', function(e) {
			e.preventDefault();
			
			log('=== UPLOAD STARTED ===', 'success');
			
			const fileInput = document.getElementById('file-input');
			const botType = document.getElementById('bot-type').value;
			const visibility = document.getElementById('visibility').value;
			
			if (fileInput.files.length === 0) {
				log('No file selected!', 'error');
				alert('Bitte wählen Sie eine Datei aus!');
				return;
			}
			
			const file = fileInput.files[0];
			log('File: ' + file.name + ' (' + Math.round(file.size / 1024) + ' KB)');
			log('Bot Type: ' + botType);
			log('Visibility: ' + visibility);
			
			// Create FormData
			const formData = new FormData();
			formData.append('file[]', file);
			formData.append('bot', botType);
			formData.append('visibility', visibility);
			
			log('FormData created');
			
			// Show progress bar
			const progressDiv = document.getElementById('progress');
			const progressBar = document.getElementById('progress-bar');
			progressDiv.style.display = 'block';
			progressBar.style.width = '0%';
			progressBar.textContent = '0%';
			
			// Create XHR
			const xhr = new XMLHttpRequest();
			
			log('XHR created');
			
			// Progress handler
			xhr.upload.addEventListener('progress', function(e) {
				if (e.lengthComputable) {
					const percent = Math.round((e.loaded / e.total) * 100);
					progressBar.style.width = percent + '%';
					progressBar.textContent = percent + '%';
					log('Upload progress: ' + percent + '%');
				}
			});
			
			// Load handler (success)
			xhr.addEventListener('load', function() {
				log('=== XHR LOAD EVENT ===', 'success');
				log('Status: ' + xhr.status);
				log('Response: ' + xhr.responseText.substring(0, 500));
				
				if (xhr.status === 200 || xhr.status === 201) {
					log('✅ Upload successful!', 'success');
					
					try {
						const response = JSON.parse(xhr.responseText);
						log('Response parsed:', 'success');
						log('Success: ' + response.success);
						log('Count: ' + response.count);
						log('Message: ' + response.message);
						
						if (response.uploaded && response.uploaded.length > 0) {
							response.uploaded.forEach(function(doc) {
								log('Document uploaded: ID=' + doc.doc_id + ', File=' + doc.filename, 'success');
							});
						}
						
						alert('✅ Upload erfolgreich!\n\n' + response.message);
						
						// Reset form
						fileInput.value = '';
						progressDiv.style.display = 'none';
						
					} catch (e) {
						log('Failed to parse response: ' + e.message, 'error');
						alert('Upload erfolgreich, aber Response konnte nicht geparst werden.');
					}
					
				} else {
					log('❌ Upload failed with status: ' + xhr.status, 'error');
					
					try {
						const response = JSON.parse(xhr.responseText);
						log('Error response: ' + JSON.stringify(response));
						alert('❌ Upload fehlgeschlagen:\n\n' + (response.message || response.error || 'Unknown error'));
					} catch (e) {
						alert('❌ Upload fehlgeschlagen (HTTP ' + xhr.status + ')');
					}
				}
			});
			
			// Error handler
			xhr.addEventListener('error', function() {
				log('=== XHR ERROR EVENT ===', 'error');
				log('Network error or CORS issue', 'error');
				alert('❌ Netzwerkfehler! Upload konnte nicht gesendet werden.');
				progressDiv.style.display = 'none';
			});
			
			// Abort handler
			xhr.addEventListener('abort', function() {
				log('=== XHR ABORT EVENT ===', 'error');
				alert('Upload abgebrochen!');
				progressDiv.style.display = 'none';
			});
			
			// Open request
			const uploadUrl = restUrl + 'dual-chatbot/v1/upload';
			log('Opening POST request to: ' + uploadUrl);
			xhr.open('POST', uploadUrl);
			
			// Set headers
			log('Setting X-WP-Nonce header: ' + nonce);
			xhr.setRequestHeader('X-WP-Nonce', nonce);
			
			// Send request
			log('Sending request...');
			xhr.send(formData);
			
			log('Request sent! Waiting for response...');
		});
		
		log('Script loaded and ready!', 'success');
	</script>
	
	<?php
	require_once __DIR__ . '/../../../wp-load.php';
	?>
</body>
</html>
