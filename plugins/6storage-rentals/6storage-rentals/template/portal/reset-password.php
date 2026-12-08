<!-- <div class="six-storage-reset-container">

    <h2>Reset Password</h2>

    <div id="six-storage-reset-message"></div>

    <div id="six-storage-reset-form" style="display:none;">

        <div class="form-group">
            <label>New Password</label>
            <input
                type="password"
                id="six-storage-new-password"
                class="form-control">
        </div>

        <div class="form-group">
            <label>Confirm Password</label>
            <input
                type="password"
                id="six-storage-confirm-password"
                class="form-control">
        </div>

        <button
            id="six-storage-reset-btn"
            type="button"
            disabled>
            Reset Password
        </button>

    </div>

</div> -->


<!-- <div class="six-storage-reset-container"
    style="max-width:520px;margin:60px auto;padding:40px;background:#ffffff;border:1px solid #e5e7eb;border-radius:16px;box-shadow:0 12px 30px rgba(0,0,0,.08);font-family:Arial,Helvetica,sans-serif;">

    <div style="text-align:center;margin-bottom:30px;">

        <div style="width:70px;height:70px;margin:0 auto 15px;background:#2563eb;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:30px;color:#fff;">
            🔒
        </div>

        <h2 style="margin:0;font-size:30px;font-weight:700;color:#1f2937;">
            Reset Password
        </h2>

        <p style="margin-top:10px;color:#6b7280;font-size:15px;line-height:22px;">
            Create a strong password to keep your account secure.
        </p>

    </div>

    <div id="six-storage-reset-message"
        style="margin-bottom:20px;font-size:14px;font-weight:600;"></div>

    <div id="six-storage-reset-form" style="display:none;">

        <div class="form-group" style="margin-bottom:22px;">

            <label style="display:block;font-size:15px;font-weight:600;color:#374151;margin-bottom:8px;">
                New Password
            </label>

            <input
                type="password"
                id="six-storage-new-password"
                class="form-control"
                placeholder="Enter new password"
                minlength="8"
                maxlength="64"
                required
                pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,64}"
                title="Minimum 8 characters, one uppercase, one lowercase, one number and one special character."
                style="width:100%;padding:14px 16px;font-size:15px;border:1px solid #d1d5db;border-radius:10px;outline:none;box-sizing:border-box;">

        </div>

        <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;padding:18px;margin-bottom:22px;">

            <div style="font-weight:600;color:#111827;margin-bottom:10px;">
                Password Requirements
            </div>

            <ul style="margin:0;padding-left:20px;color:#6b7280;font-size:14px;line-height:26px;">
                <li>Minimum <strong>8 characters</strong></li>
                <li>At least <strong>1 uppercase</strong> letter</li>
                <li>At least <strong>1 lowercase</strong> letter</li>
                <li>At least <strong>1 number</strong></li>
                <li>At least <strong>1 special character</strong> (@$!%*?&)</li>
            </ul>

        </div>

        <div class="form-group" style="margin-bottom:28px;">

            <label style="display:block;font-size:15px;font-weight:600;color:#374151;margin-bottom:8px;">
                Confirm Password
            </label>

            <input
                type="password"
                id="six-storage-confirm-password"
                class="form-control"
                placeholder="Confirm new password"
                minlength="8"
                maxlength="64"
                required
                style="width:100%;padding:14px 16px;font-size:15px;border:1px solid #d1d5db;border-radius:10px;outline:none;box-sizing:border-box;">

        </div>

        <button
            id="six-storage-reset-btn"
            type="button"
            disabled
            style="width:100%;padding:15px;background:#2563eb;color:#fff;border:none;border-radius:10px;font-size:16px;font-weight:600;cursor:pointer;transition:.3s;">

            Reset Password

        </button>

    </div>

</div> -->



<div class="six-storage-reset-container"
    style="max-width:520px;margin:60px auto;padding:40px;background:#ffffff;border:1px solid #e5e7eb;border-radius:16px;box-shadow:0 12px 30px rgba(0,0,0,.08);font-family:Arial,Helvetica,sans-serif;">

    <div style="text-align:center;margin-bottom:30px;">

        <div style="width:70px;height:70px;margin:0 auto 15px;background:#2563eb;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:30px;color:#fff;">
            🔒
        </div>

        <h2 style="margin:0;font-size:30px;font-weight:700;color:#1f2937;">
            Reset Password
        </h2>

        <p style="margin-top:10px;color:#6b7280;font-size:15px;line-height:22px;">
            Create a strong password to keep your account secure.
        </p>

    </div>

    <div id="six-storage-reset-message"
        style="margin-bottom:20px;font-size:14px;font-weight:600;"></div>

    <!-- Required because signup validator expects these IDs -->
    <div id="six-storage-sign-up-response" style="display:none;"></div>
    <div id="six-storage-signupUserName-err" style="display:none;"></div>

    <div id="six-storage-reset-form" style="display:none;">

        <div class="form-group" style="margin-bottom:22px;">

            <label style="display:block;font-size:15px;font-weight:600;color:#374151;margin-bottom:8px;">
                New Password
            </label>

            <div style="position:relative;">

                <input
                    type="password"
                    id="six-storage-new-password"
                    class="form-control"
                    placeholder="Enter new password"
                    minlength="8"
                    maxlength="64"
                    required
                    pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,64}"
                    title="Minimum 8 characters, one uppercase, one lowercase, one number and one special character."
                    style="width:100%;padding:14px 45px 14px 16px;font-size:15px;border:1px solid #d1d5db;border-radius:10px;outline:none;box-sizing:border-box;">

                <span
                    id="toggle-new-password"
                    style="position:absolute;right:15px;top:50%;transform:translateY(-50%);cursor:pointer;font-size:18px;user-select:none;">
                    👁️
                </span>

        </div>

        <div id="six-storage-reset-password-response"
            style="display:none;margin-top:10px;color:#dc2626;">
        </div>

        <!-- <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;padding:18px;margin-bottom:22px;">

            <div style="font-weight:600;color:#111827;margin-bottom:10px;">
                Password Requirements
            </div>

            <ul style="margin:0;padding-left:20px;color:#6b7280;font-size:14px;line-height:26px;">
                <li>Minimum <strong>8 characters</strong></li>
                <li>At least <strong>1 uppercase</strong> letter</li>
                <li>At least <strong>1 lowercase</strong> letter</li>
                <li>At least <strong>1 number</strong></li>
                <li>At least <strong>1 special character</strong> (@$!%*?&)</li>
            </ul>

        </div> -->

        <div class="form-group" style="margin-bottom:28px;">

            <label style="display:block;font-size:15px;font-weight:600;color:#374151;margin-bottom:8px;">
                Confirm Password
            </label>

            <div style="position:relative;">

                <input
                    type="password"
                    id="six-storage-confirm-password"
                    class="form-control"
                    placeholder="Confirm new password"
                    minlength="8"
                    maxlength="64"
                    required
                    style="width:100%;padding:14px 45px 14px 16px;font-size:15px;border:1px solid #d1d5db;border-radius:10px;outline:none;box-sizing:border-box;">

                <span
                    id="toggle-confirm-password"
                    style="position:absolute;right:15px;top:50%;transform:translateY(-50%);cursor:pointer;font-size:18px;user-select:none;">
                    👁️
                </span>

            </div>

        </div>

        <button
            id="six-storage-reset-btn"
            type="button"
            disabled
            style="width:100%;padding:15px;background:#2563eb;color:#fff;border:none;border-radius:10px;font-size:16px;font-weight:600;cursor:pointer;transition:.3s;">

            Reset Password

        </button>

    </div>

</div>