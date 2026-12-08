<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
function showform(){
	?>
<!--start-->
	<div class="container_eDoc">
		<center><p>APPLICATION FOR EMPLOYMENT</p></center>
		<center><h1><!-- company name here--></h1></center>
		<div class="BorderText">
			<center><p>We consider applicants for all positions without regard to race, religion, creed, color, gender, national origin, citizenship status, age, disability, marital or veteran status, sexual orientation, or any other legally protected status.</p></center>
		</div>
		<p><b>INDICATE POSITION(S) DESIRED</b>:</p>
		<form method="post" action="#" id="edocForm" name="Application" class="form-validate" autocomplete="off" enctype="multipart/form-data">
		<div class="form-input-float">
			<input  type="text" name="lastName" id="lastName" placeholder="Last Name" size="20" class="inputbox row33 required" aria-required="true" required="required">
			<input placeholder="First Name" type="text" name="firstName" id="firstName" size="20" class="inputbox row33  required" aria-required="true" required="required">
			<input placeholder="Middle Initial" type="text" name="middleName" id="middleName" class="inputbox row33 " size="20">
		</div>
		<div class="form-input-float">
			<input placeholder="Address" type="text" name="address" id="address" size="27" class="inputbox row33 required" aria-required="true" required="required">
			<input placeholder="City" type="text" name="city" id="city" size="7" class="inputbox row33 required" aria-required="true" required="required">
			<input placeholder="State" type="text" name="state" id="state" size="7" class="inputbox row16 required" aria-required="true" required="required">
			<input placeholder="Zip" type="text" class="inputbox row16" name="zip" id="zip" maxlength="5" size="7">
		</div>
		<div class="form-input-float">
			<input placeholder="Telephone" type="number" class="inputbox row33"  name="phoneNumber" id="phoneNumber" size="12">
			<input placeholder="Date of Birth" type="text" name="DOB" id="DOB" size="9" class="inputbox row33  required" aria-required="true" required="required">
			<!--<input placeholder="Social Security Number" class="inputbox row33 " type="text" name="SS" id="SS" size="11">-->
		</div>
		<div class="content-box">
			<p><b>HOW DID YOU HEAR ABOUT US? :</b></p>
			<div class="form-input-float list-spans">
				<span><input type="checkbox" name="walkin" id="walkin">Walk-in</span>
				<span><input type="checkbox" name="advertisement" id="advertisement">Advertisement</span>
				<span><input type="checkbox" name="friend" id="friend">Friend</span>
				<span><input type="checkbox" name="agency" id="agency">Employment Agency</span>
				<span><input type="checkbox" name="relative" id="relative">Relative</span>
				<span><input type="checkbox" name="other" id="other">Other</span>
			</div>
		</div>
			<div class="line_form">If other, please specify:
				<span class="right"><input type="text" name="otherspecify" id="otherspecify" size="50"></span>
			</div>
			<div class="line_form">Are you under 18 years of age?
				<span class="right">Yes<input type="radio" value="Yes" name="under18" id="under18">&nbsp;No<input  value="No" type="radio" name="under18" id="under18no"></span>
			</div>
			<div class="line_form">Have you ever filled an application with us before?
				<span class="right">Yes<input value="Yes" type="radio" name="app" id="appyes">&nbsp;No<input value="No" type="radio" name="app" id="appno"></span>
			</div>
			<div class="line_form">If yes, please indicate date:
				<span class="right">
				<input type="text" name="appdate" id="appdate" size="50"></span>
			</div>
			<div class="line_form">Are you currently employed?
				<span class="right">Yes<input  value="Yes" type="radio" name="current" id="current">&nbsp;No<input  value="No" type="radio" name="currentno" id="currentno"></span>
			</div>
			<div class="line_form">May we contact your present employer?
				<span class="right">Yes<input type="radio" name="contactemployer" id="contactemployeryes">&nbsp;No<input type="radio" name="contactemployer" id="contactemployer"></span>
			</div>
			<div class="line_form">
				<p>Are you prevented from lawfully becoming employed in this Country because of Visa of Immmigration Status?</p>
				<i>Proof of citizenship or immigration status will be required upon employment</i>
				
				<span class="right">Yes<input type="radio" Value="Yes" name="visa" id="visayes">&nbsp;No<input Value="No" type="radio" name="visa" id="visano"></span>
			</div>
			<div class="line_form">
				On what date would you be able to start work?
				<span class="right">
				<input type="text" name="dateStart" id="dateStart" size="50"></span>
			</div>
			
			<div class="form-input-float line_form list-spans">
				<p>Your work availability:</p>
				<span><input type="checkbox" name="fulltime" id="fulltime">Full Time</span>
				<span><input type="checkbox" name="parttime" id="parttime">Part Time</span>
				<span><input type="checkbox" name="shiftwork" id="shiftwork">Shift Work</span>
				<span><input type="checkbox" name="temp" id="temp">Temporary</span>
				<span><input type="checkbox" name="days" id="days">Days</span>
				<span><input type="checkbox" name="evenings" id="evenings">Evenings</span>
				<span><input type="checkbox" name="nights" id="nights">Nights</span>
				<span><input type="checkbox" name="weekends" id="weekends">Weekends</span>
			</div>
			<div class="line_form">
				Are you currently on "lay-off" status and subject to recall?
				<span class="right">Yes<input value="Yes" type="radio" name="layoff" id="layoffyes">&nbsp;No<input value="No" type="radio" name="layoff" id="layoffno"></span>
			</div>
			<div class="line_form">
				Can you travel if a job requires it?
				<span class="right">Yes<input value="Yes" type="radio" name="jobtravel" id="jobtravelyes">&nbsp;No<input value="No" type="radio" name="jobtravel" id="jobtravelno"></span>
			</div>

			<div class="line_form">
				Have you been convicted of a felony in any jurisdiction?
				<span class="right">Yes<input value="Yes" type="radio"  name="convicted" id="convictedyes">&nbsp;No<input value="No" type="radio"  name="convicted" id="convictedno"></span>
			</div>

			<div class="line_form">
				If yes, please explain:
				<span class="right"><input type="text" name="convictedother" id="convictedother" size="50"></span>
			</div>
			<div class="BorderText2 line_form">
				<center><p>State any additional information you feel may be helpful to us in considering your application.</p></center>
			</div>
			<div class="line_form">
				<center><textarea name="additionalinfo" cols="70" rows="4"></textarea></center>
			</div>
			<br>
			<div class="BorderText3">
				<center><p>Note to Applicants: DO NOT ANSWER THE FOLLOWING QUESTIONS UNLESS YOU HAVE BEEN
		INFORMED ABOUT THE REQUIREMENTS OF THE JOB FOR WHICH YOU ARE APPLYING</p></center>
				<p>Are you capable of performing in a reasonable manner, with or without a reasonable
		Accommodation, the activities in the job or occupation for which you have applied?
		A description of the activities involved in such a job or occupation is attached?
					&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
		Yes<input type="checkbox" name="attached" id="">&nbsp;No<input type="checkbox" name="attached" id="">
				</p>
			</div>
			<br>
			<h2>Education</h2>
			<table border="1">
				<tbody><tr>
					<td></td>
					<td><b>Name and Address of School</b></td>
					<td><b>Course of Study</b></td>
					<td><b>Years Completed</b></td>
					<td><b>Diploma Degree</b></td>
				</tr>
				<tr>
					<td><b>High School</b></td>
					<td><input type="text" name="value1" id="value1" size="20"></td>
					<td><input type="text" name="value2" id="value2" size="15"></td>
					<td><input type="text" name="value3" id="value3" size="15"></td>
					<td><input type="text" name="value4" id="value4" size="15"></td>
				</tr>
				<tr>
					<td><b>Undergraduate College</b></td>
					<td><input type="text" name="value5" id="value5" size="20"></td>
					<td><input type="text" name="value6" id="value6" size="15"></td>
					<td><input type="text" name="value7" id="value" size="15"></td>
					<td><input type="text" name="value8" id="value8" size="15"></td>
				</tr>
				<tr>
					<td><b>Graduate College</b></td>
					<td><input type="text" name="value9" id="value9" size="20"></td>
					<td><input type="text" name="value10" id="value10" size="15"></td>
					<td><input type="text" name="value11" id="value11" size="15"></td>
					<td><input type="text" name="value12" id="value12" size="15"></td>
				</tr>
				<tr>
					<td><b>Other (Specify)</b></td>
					<td><input type="text" name="value13" id="value13" size="20"></td>
					<td><input type="text" name="value14" id="value14" size="15"></td>
					<td><input type="text" name="value15" id="value15" size="15"></td>
					<td><input type="text" name="value16" id="value16" size="15"></td>
				</tr>
			</tbody></table>
			<br>
			<div class="BorderText3">
				<center><h2>OPTIONAL</h2></center>
				<p>If you would like to be considered for a position which requires proficiency in another language, please indicate by checking the box and indicating the language(s) in which you are fluent.</p>
		Yes<input type="checkbox" name="fluent" id="fluent">&nbsp;Fluent in:<input type="text" name="fluentin" id="fluentin" size="30">
				<p></p>
			</div>
			<br>
			<center><h2>Specialized Skills &amp; Qualifications:</h2></center>
			<p><b>Check all which apply:</b></p>
			<p>Please List current Professional Certifications, registrations, and licenses. Please include state of issuance, and expiration dates if applicable.</p>
			<div class="form-input-float list-checkbox">
				<table class="noBorder" border="0">
					<tr>
						<td width="30"><input type="checkbox" name="certA" id="certA"></td>
						<td><input type="text" name="certAvalue" id="certAvalue" size="50"></td>
					</tr>
					<tr>
						<td><input type="checkbox" name="certB" id="certB"></td>
						<td><input type="text" name="certBvalue" id="certBvalue" size="50"></td>
					</tr>
					<tr>
						<td><input type="checkbox" name="certC" id="certC"></td>
						<td><input type="text" name="certCvalue" id="certCvalue" size="50"></td>
					</tr>
					<tr>
						<td><input type="checkbox" name="certD" id="certD"></td>
						<td><input type="text" name="certDvalue" id="certDvalue" size="50"></td>
					</tr>
					<tr>
						<td><input type="checkbox" name="certE" id="certE"></td>
						<td><input type="text" name="certEvalue" id="certEvalue" size="50"></td>
					</tr>
			</div>
			<div class="BorderText3">
				<h2>Describe any specialized training, apprenticeships, skills, or experience with special population:</h2>
				<textarea name="specialtraining" cols="70" rows="4"></textarea>
				<br>
			</div>
			<br>
			<div class="BorderText3">
				<h2>Describe any job-related training received in the United States military:</h2>
				<textarea name="jobtraining" cols="70" rows="4"></textarea>
				<br>
			</div>
			<br>
			<div class="Employers">
				<h2>Former Employers</h2>
				<p>(List below your last four employers, starting with the most recent one first.)
				</p><center>
					<table border="1">
						<tbody><tr>
							<td width="50px"></td>
							<td><b>Date(M/Y):</b></td>
							<td><b>Name &amp; Address of Employer:</b></td>
							<td><b>Salary:</b></td>
							<td><b>Position:</b></td>
							<td><b>Duties:</b></td>
							<td><b>Reason for Leaving:</b></td>
						</tr>
						<tr>
							<td><b>From:</b></td>
							<td><textarea name="val1" cols="7" rows="5"></textarea></td>
							<td rowspan="2"><textarea name="val2" cols="15" rows="10"></textarea></td>
							<td rowspan="2"><textarea name="val3" cols="15" rows="10"></textarea></td>
							<td><textarea name="val4" cols="7" rows="5"></textarea></td>
							<td rowspan="2"><textarea name="val5" cols="15" rows="10"></textarea></td>
							<td rowspan="2"><textarea name="val6" cols="15" rows="10"></textarea></td>
						</tr>
						<tr>
							<td><b>To:</b></td>
							<td><textarea name="val7" cols="7" rows="5"></textarea></td>
							<td><textarea name="val8" cols="7" rows="5"></textarea></td>
						</tr>
						<tr>
							<td><b>From:</b></td>
							<td><textarea name="val9" cols="7" rows="5"></textarea></td>
							<td rowspan="2"><textarea name="val10" cols="15" rows="10"></textarea></td>
							<td rowspan="2"><textarea name="val11" cols="15" rows="10"></textarea></td>
							<td><textarea name="val12" cols="7" rows="5"></textarea></td>
							<td rowspan="2"><textarea name="val13" cols="15" rows="10"></textarea></td>
							<td rowspan="2"><textarea name="val14" cols="15" rows="10"></textarea></td>
						</tr>
						<tr>
							<td><b>To:</b></td>
							<td><textarea name="val15" cols="7" rows="5"></textarea></td>
							<td><textarea name="val16" cols="7" rows="5"></textarea></td>
						</tr>
						<tr>
							<td><b>From:</b></td>
							<td><textarea name="val17" cols="7" rows="5"></textarea></td>
							<td rowspan="2"><textarea name="val18" cols="15" rows="10"></textarea></td>
							<td rowspan="2"><textarea name="val19" cols="15" rows="10"></textarea></td>
							<td><textarea name="val20" cols="7" rows="5"></textarea></td>
							<td rowspan="2"><textarea name="val21" cols="15" rows="10"></textarea></td>
							<td rowspan="2"><textarea name="val22" cols="15" rows="10"></textarea></td>
						</tr>
						<tr>
							<td><b>To:</b></td>
							<td><textarea name="val23" cols="7" rows="5"></textarea></td>
							<td><textarea name="val24" cols="7" rows="5"></textarea></td>
						</tr>
						<tr>
							<td><b>From:</b></td>
							<td><textarea name="val25" cols="7" rows="5"></textarea></td>
							<td rowspan="2"><textarea name="val26" cols="15" rows="10"></textarea></td>
							<td rowspan="2"><textarea name="val27" cols="15" rows="10"></textarea></td>
							<td><textarea name="val28" cols="7" rows="5"></textarea></td>
							<td rowspan="2"><textarea name="val29" cols="15" rows="10"></textarea></td>
							<td rowspan="2"><textarea name="val30" cols="15" rows="10"></textarea></td>
						</tr>
						<tr>
							<td><b>To:</b></td>
							<td><textarea name="val31" cols="7" rows="5"></textarea></td>
							<td><textarea name="val32" cols="7" rows="5"></textarea></td>
						</tr>
					</tbody></table>
				</center>
			</div>
			<br>
			<h2>References</h2><p>(Please include at least two supervisors)</p>
			<div class="BorderText3 bottom-form">
				<div class="form-input-float">
					<input type="text" placeholder="Name" name="ref1name" id="ref1name" size="20" class="inputbox row50 required" aria-required="true" required="required">
					<input  placeholder="Phone" type="text" name="ref1phone" id="ref1phone" size="20" class="inputbox required row50" aria-required="true" required="required">
					<textarea placeholder="address" name="ref1address" cols="40" rows="4" class="inputbox row100 required" aria-required="true" required="required"></textarea>
				</div>

				<div class="form-input-float">
					<input type="text" placeholder="Name" name="ref2name" id="ref2name" size="20" class="inputbox row50 required" aria-required="true" required="required">
					<input  placeholder="Phone" type="text" name="ref2phone" id="ref2phone" size="20" class="inputbox required row50" aria-required="true" required="required">
					<textarea placeholder="address" name="ref2address" cols="40" rows="4" class="inputbox row100 required" aria-required="true" required="required"></textarea>
				</div>

				<div class="form-input-float">
					<input type="text" placeholder="Name" name="ref3name" id="ref3name" size="20" class="inputbox row50 required" aria-required="true" required="required">
					<input  placeholder="Phone" type="text" name="ref3phone" id="ref3phone" size="20" class="inputbox required row50" aria-required="true" required="required">
					<textarea placeholder="address" name="ref3address" cols="40" rows="4" class="inputbox row100 required" aria-required="true" required="required"></textarea>
				</div>
			</div>
			<br>
			<h1>APPLICANT'S STATEMENT</h1>
			<p>I certify that the answers given herein are true and complete to the best of my knowledge.  I authorize the release any information regarding my employment.  I also authorize <!--Insert Company name variable here--> to check my background for any criminal record.</p>
			<p>This application for employment shall be considered active for a period of time not to exceed 90 days.  Any applicant wishing to be considered for employment beyond this time period should inquire as to whether or not applications are being accepted at that time.</p>
			<p>I hereby understand and acknowledge that, unless otherwise defined by applicable law, any employment relationship with this organization is of at will employment in certain jurisdictions and that relationship may or may not be changed by any written document or by conduct unless such change is specifically acknowledge in writing by an authorized executive of this organization.</p>
			<p>In the event of employment, I understand that false or misleading information given in my application or interview(s) may result in immediate discharge from employment from our organization. I understand that I am required to abide by all rules and regulation set forth by the employer.</p>
			<br>
			<div class="form-input-float">
				<span class="sigature_name">Signature of Applicant:</span><input type="text" size="25" name="signature" id="signature"><input type="text" size="12" name="datesubmit" id="datesubmit" value="<?php echo date('F  d , Y');?>"></p>
			</div>
			<p>
				<button class="button validate" name="submit" type="submit">Submit</button>
			</p>
			<input type="hidden" name="option" value="com_edoc_application">
			<input type="hidden" name="controller" value="form">
			<?php wp_nonce_field( 'process-form', 'nonce' );?>
			<input type="hidden" name="task" value="save">
		</form>
	</div>
	<br>
	<div>
	</div>
	<br>
	<br>
	<link type="text/css" href="<?php echo WP_PLUGIN_URL; ?>/edoc-employee-application/css/styles.css" rel="stylesheet">
		<?php
}
?>