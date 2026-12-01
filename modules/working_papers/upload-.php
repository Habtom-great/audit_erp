<?php
include '../../config/database.php';
include '../../includes/header.php';

$engagement_id = $_GET['engagement_id'] ?? 0;

/* ======================
   UPLOAD FILE
====================== */
if(isset($_POST['upload'])){

    $title = $_POST['title'];
    $description = $_POST['description'];

    $file = $_FILES['file']['name'];
    $tmp  = $_FILES['file']['tmp_name'];

    $allowed = ['pdf','doc','docx','png','jpg','jpeg'];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

    if(!in_array($ext, $allowed)){
        echo "<script>alert('Invalid file type');</script>";
    } else {

        $newFile = time() . "_" . $file;
        $path = "../../uploads/workpapers/" . $newFile;

        if(!is_dir("../../uploads/workpapers/")){
            mkdir("../../uploads/workpapers/", 0777, true);
        }

        move_uploaded_file($tmp, $path);

        $stmt = $conn->prepare("
            INSERT INTO audit_working_papers
            (engagement_id, title, description, file_name, file_path, file_type)
            VALUES (?,?,?,?,?,?)
        ");

        $stmt->execute([
            $engagement_id,
            $title,
            $description,
            $file,
            $path,
            $ext
        ]);

        echo "<script>alert('Working Paper Uploaded'); window.location='upload.php?engagement_id=$engagement_id';</script>";
    }
}

/* ======================
   FETCH FILES
====================== */
$stmt = $conn->prepare("
    SELECT * FROM audit_working_papers
    WHERE engagement_id=?
    ORDER BY id DESC
");
$stmt->execute([$engagement_id]);
?>

<div class="container-fluid">
<div class="row">

<?php include '../../includes/sidebar.php'; ?>

<div class="col-md-10 content">

<!-- HEADER -->
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4>Working Papers</h4>

    <a href="../engagements/view_engagement.php?id=<?= $engagement_id ?>"
       class="btn btn-secondary btn-sm">
        Back
    </a>
</div>

<!-- UPLOAD FORM -->
<div class="card shadow-sm mb-3">

    <div class="card-header bg-info text-white">
        Upload Audit Evidence
    </div>

    <div class="card-body">

        <form method="POST" enctype="multipart/form-data">

            <div class="row g-2">

                <div class="col-md-6">
                    <input name="title"
                           class="form-control form-control-sm"
                           placeholder="Working Paper Title"
                           required>
                </div>

                <div class="col-md-6">
                    <input type="file"
                           name="file"
                           class="form-control form-control-sm"
                           required>
                </div>

                <div class="col-md-12">
                    <textarea name="description"
                              class="form-control form-control-sm"
                              placeholder="Description (Audit Evidence details)"></textarea>
                </div>

            </div>

            <button class="btn btn-info btn-sm mt-3 w-100" name="upload">
                Upload Evidence
            </button>

        </form>

    </div>

</div>

<!-- FILE LIST -->
<div class="card shadow-sm">

    <div class="card-header bg-dark text-white">
        Working Papers Register
    </div>

    <div class="card-body table-responsive">

        <table class="table table-hover align-middle">

            <thead class="table-dark">
                <tr>
                    <th>Title</th>
                    <th>Description</th>
                    <th>Type</th>
                    <th>File</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

            <?php while($row = $stmt->fetch(PDO::FETCH_ASSOC)): ?>

                <tr>

                    <td><?= $row['title'] ?></td>
                    <td><?= $row['description'] ?></td>
                    <td>
                        <span class="badge bg-secondary">
                            <?= strtoupper($row['file_type']) ?>
                        </span>
                    </td>

                    <td>
                        <a href="<?= $row['file_path'] ?>"
                           target="_blank"
                           class="btn btn-sm btn-primary">
                            View
                        </a>
                    </td>

                    <td>
                        <a href="delete_wp.php?id=<?= $row['id'] ?>&engagement_id=<?= $engagement_id ?>"
                           class="btn btn-danger btn-sm"
                           onclick="return confirm('Delete file?')">
                            Delete
                        </a>
                    </td>

                </tr>

            <?php endwhile; ?>

            </tbody>

        </table>

    </div>

</div>

</div>
</div>
</div>