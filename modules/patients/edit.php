<?php
/**
 * Edit Patient - AfyaScan AI
 */

$pageTitle = "Edit Patient";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

$patient_id = intval(get('id'));

if (empty($patient_id)) {
    redirect('list.php');
}

$stmt = $conn->prepare("SELECT * FROM patients WHERE patient_id = ? AND is_active = 1");
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    redirect('list.php');
}

$patient = $result->fetch_assoc();
$stmt->close();

$error = '';
$success = '';

if (isPost()) {
    $first_name = sanitize(post('first_name'));
    $surname = sanitize(post('surname'));
    $date_of_birth = post('date_of_birth');
    $sex = post('sex');
    $village = sanitize(post('village')) ?: '-';
    $sub_county = sanitize(post('sub_county')) ?: '-';
    $county = sanitize(post('county')) ?: '-';
    $district = sanitize(post('district'));
    $contact_number = sanitize(post('contact_number')) ?: '-';
    $next_of_kin_name = sanitize(post('next_of_kin_name')) ?: '-';
    $next_of_kin_relationship = sanitize(post('next_of_kin_relationship')) ?: '-';
    $next_of_kin_contact_number = sanitize(post('next_of_kin_contact_number')) ?: '-';
    $tribe = sanitize(post('tribe')) ?: '-';
    $race = sanitize(post('race')) ?: '-';
    $hospital = sanitize(post('hospital'));
    $unit = sanitize(post('unit')) ?: '-';
    $ward = sanitize(post('ward')) ?: '-';
    $ip_number = sanitize(post('ip_number')) ?: '-';
    $op_number = sanitize(post('op_number')) ?: '-';
    $hiv_status = sanitize(post('hiv_status'));

    $age = 0;
    if (!empty($date_of_birth)) {
        $dob = new DateTime($date_of_birth);
        $today = new DateTime();
        $age = $today->diff($dob)->y;
    }

    if (empty($first_name)) {
        $error = 'First name is required';
    } elseif (empty($surname)) {
        $error = 'Surname is required';
    } elseif (empty($date_of_birth)) {
        $error = 'Date of birth is required';
    } elseif ($age > 120) {
        $error = 'Invalid date of birth. Age must be 120 years or below';
    } elseif (empty($sex)) {
        $error = 'Sex is required';
    } elseif (!in_array($sex, ['male', 'female'])) {
        $error = 'Invalid sex value. Must be male or female';
    } elseif (empty($district)) {
        $error = 'District is required';
    } elseif (empty($hospital)) {
        $error = 'Hospital is required';
    } elseif (empty($hiv_status)) {
        $error = 'HIV status is required for clinical context';
    } else {
        if ($contact_number !== '-' && !isValidPhone($contact_number)) {
            $error = 'Invalid contact number format. Use +256XXXXXXXXX or 0XXXXXXXXX';
        } elseif ($next_of_kin_contact_number !== '-' && !isValidPhone($next_of_kin_contact_number)) {
            $error = 'Invalid next of kin contact number format';
        } else {
            $old_values = $patient;

            $stmt = $conn->prepare("UPDATE patients SET
                first_name = ?, surname = ?, age = ?, date_of_birth = ?, sex = ?, hiv_status = ?,
                village = ?, sub_county = ?, county = ?, district = ?, contact_number = ?,
                next_of_kin_name = ?, next_of_kin_relationship = ?, next_of_kin_contact_number = ?,
                tribe = ?, race = ?, hospital = ?, unit = ?, ward = ?,
                ip_number = ?, op_number = ?
                WHERE patient_id = ?");

            $stmt->bind_param("ssissssssssssssssssssi",
                $first_name, $surname, $age, $date_of_birth, $sex, $hiv_status,
                $village, $sub_county, $county, $district, $contact_number,
                $next_of_kin_name, $next_of_kin_relationship, $next_of_kin_contact_number,
                $tribe, $race, $hospital, $unit, $ward,
                $ip_number, $op_number, $patient_id
            );

            if ($stmt->execute()) {
                logActivity($conn, 'update_patient', 'patient', $patient_id, $old_values, [
                    'first_name' => $first_name,
                    'surname' => $surname,
                    'age' => $age,
                    'hiv_status' => $hiv_status
                ]);

                $success = "Patient updated successfully.";
                $patient = array_merge($patient, [
                    'first_name' => $first_name,
                    'surname' => $surname,
                    'age' => $age,
                    'date_of_birth' => $date_of_birth,
                    'sex' => $sex,
                    'hiv_status' => $hiv_status,
                    'village' => $village,
                    'sub_county' => $sub_county,
                    'county' => $county,
                    'district' => $district,
                    'contact_number' => $contact_number,
                    'next_of_kin_name' => $next_of_kin_name,
                    'next_of_kin_relationship' => $next_of_kin_relationship,
                    'next_of_kin_contact_number' => $next_of_kin_contact_number,
                    'tribe' => $tribe,
                    'race' => $race,
                    'hospital' => $hospital,
                    'unit' => $unit,
                    'ward' => $ward,
                    'ip_number' => $ip_number,
                    'op_number' => $op_number
                ]);

                header("refresh:2;url=view.php?id={$patient_id}");
            } else {
                $error = "Error updating patient: " . $conn->error;
            }

            $stmt->close();
        }
    }
}

require_once '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">Edit patient record</div>
            <h1><?= htmlspecialchars($patient['first_name'] . ' ' . $patient['surname']) ?></h1>
            <p>
                Update patient demographics, facility information, and clinical context.
                <strong><?= htmlspecialchars($patient['patient_number']) ?></strong>
            </p>
        </div>
        <div class="afya-command-actions">
            <a href="view.php?id=<?= (int) $patient_id ?>" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left"></i> View Patient
            </a>
            <a href="list.php" class="btn btn-outline-primary">
                <i class="fas fa-list"></i> Registry
            </a>
        </div>
    </section>

    <?php if (!empty($error)): ?>
        <?php echo showError($error); ?>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <?php echo showSuccess($success); ?>
    <?php endif; ?>

    <form method="POST" action="" data-validate class="afya-form-shell">
        <div class="afya-form-main">
            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Personal Information</h2>
                        <p>Core patient demographics used across the screening workflow.</p>
                    </div>
                </div>
                <div class="afya-form-grid">
                    <div class="form-group">
                        <label>First Name <span class="required">*</span></label>
                        <input type="text" name="first_name" class="form-control" required value="<?= htmlspecialchars($patient['first_name']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Surname <span class="required">*</span></label>
                        <input type="text" name="surname" class="form-control" required value="<?= htmlspecialchars($patient['surname']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Date of Birth <span class="required">*</span></label>
                        <input type="date" name="date_of_birth" id="date_of_birth" class="form-control" required max="<?= date('Y-m-d') ?>" value="<?= htmlspecialchars($patient['date_of_birth']) ?>">
                        <span class="help-text">Used for age calculation and reporting context.</span>
                    </div>
                    <div class="form-group">
                        <label>Age</label>
                        <input type="number" id="age" class="form-control" readonly value="<?= (int) $patient['age'] ?>">
                    </div>
                    <div class="form-group">
                        <label>Sex <span class="required">*</span></label>
                        <select name="sex" class="form-select" required>
                            <option value="">Select Sex</option>
                            <option value="male" <?= $patient['sex'] == 'male' ? 'selected' : '' ?>>Male</option>
                            <option value="female" <?= $patient['sex'] == 'female' ? 'selected' : '' ?>>Female</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>HIV Status <span class="required">*</span></label>
                        <select name="hiv_status" class="form-select" required>
                            <option value="">Select HIV Status</option>
                            <option value="unknown" <?= $patient['hiv_status'] == 'unknown' ? 'selected' : '' ?>>Unknown</option>
                            <option value="negative" <?= $patient['hiv_status'] == 'negative' ? 'selected' : '' ?>>Negative</option>
                            <option value="positive" <?= $patient['hiv_status'] == 'positive' ? 'selected' : '' ?>>Positive</option>
                        </select>
                        <span class="help-text">Required for clinical context and screening review.</span>
                    </div>
                    <div class="form-group">
                        <label>Tribe</label>
                        <input type="text" name="tribe" class="form-control" value="<?= htmlspecialchars($patient['tribe']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Race</label>
                        <input type="text" name="race" class="form-control" value="<?= htmlspecialchars($patient['race']) ?>">
                    </div>
                </div>
            </section>

            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Location and Contact</h2>
                        <p>Community location and contact information.</p>
                    </div>
                </div>
                <div class="afya-form-grid">
                    <div class="form-group">
                        <label>Village</label>
                        <input type="text" name="village" class="form-control" value="<?= htmlspecialchars($patient['village']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Sub-County</label>
                        <input type="text" name="sub_county" class="form-control" value="<?= htmlspecialchars($patient['sub_county']) ?>">
                    </div>
                    <div class="form-group">
                        <label>County</label>
                        <input type="text" name="county" class="form-control" value="<?= htmlspecialchars($patient['county']) ?>">
                    </div>
                    <div class="form-group">
                        <label>District <span class="required">*</span></label>
                        <input type="text" name="district" class="form-control" required value="<?= htmlspecialchars($patient['district']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Contact Number</label>
                        <input type="tel" name="contact_number" class="form-control" placeholder="+256700123456 or 0700123456" value="<?= htmlspecialchars($patient['contact_number']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Next of Kin Name</label>
                        <input type="text" name="next_of_kin_name" class="form-control" value="<?= htmlspecialchars($patient['next_of_kin_name']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Relationship</label>
                        <input type="text" name="next_of_kin_relationship" class="form-control" placeholder="e.g., spouse, parent" value="<?= htmlspecialchars($patient['next_of_kin_relationship']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Next of Kin Contact</label>
                        <input type="tel" name="next_of_kin_contact_number" class="form-control" placeholder="+256700123456" value="<?= htmlspecialchars($patient['next_of_kin_contact_number']) ?>">
                    </div>
                </div>
            </section>

            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Facility Information</h2>
                        <p>Hospital identifiers and care location.</p>
                    </div>
                </div>
                <div class="afya-form-grid">
                    <div class="form-group afya-form-span-2">
                        <label>Hospital <span class="required">*</span></label>
                        <input type="text" name="hospital" class="form-control" required value="<?= htmlspecialchars($patient['hospital']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Unit</label>
                        <input type="text" name="unit" class="form-control" value="<?= htmlspecialchars($patient['unit']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Ward</label>
                        <input type="text" name="ward" class="form-control" value="<?= htmlspecialchars($patient['ward']) ?>">
                    </div>
                    <div class="form-group">
                        <label>IP Number</label>
                        <input type="text" name="ip_number" class="form-control" placeholder="Inpatient Number" value="<?= htmlspecialchars($patient['ip_number']) ?>">
                    </div>
                    <div class="form-group">
                        <label>OP Number</label>
                        <input type="text" name="op_number" class="form-control" placeholder="Outpatient Number" value="<?= htmlspecialchars($patient['op_number']) ?>">
                    </div>
                </div>
            </section>
        </div>

        <aside class="afya-form-side">
            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Save Changes</h2>
                    </div>
                </div>
                <div class="afya-side-actions">
                    <button type="submit" class="btn btn-primary">Update Patient</button>
                    <a href="view.php?id=<?= (int) $patient_id ?>" class="btn btn-outline-primary">Cancel</a>
                    <a href="list.php" class="btn btn-outline-secondary">Back to Registry</a>
                </div>
            </section>
        </aside>
    </form>
</div>

<script>
document.getElementById('date_of_birth').addEventListener('change', function() {
    const dobInput = this.value;
    const ageInput = document.getElementById('age');
    const submitButton = document.querySelector('button[type="submit"]');

    if (dobInput) {
        const dob = new Date(dobInput);
        const today = new Date();
        let age = today.getFullYear() - dob.getFullYear();
        const monthDiff = today.getMonth() - dob.getMonth();

        if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < dob.getDate())) {
            age--;
        }

        ageInput.value = age >= 0 ? age : 0;

        ageInput.style.borderColor = '#10B981';
        ageInput.style.background = '#ECFDF5';
        submitButton.disabled = false;
        submitButton.style.opacity = '1';
        submitButton.style.cursor = 'pointer';
    } else {
        ageInput.value = '';
    }
});

window.addEventListener('load', function() {
    const dobInput = document.getElementById('date_of_birth');
    if (dobInput.value) {
        dobInput.dispatchEvent(new Event('change'));
    }
});
</script>

<?php require_once '../../includes/footer.php'; ?>
