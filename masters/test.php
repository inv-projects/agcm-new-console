<?php
// service_terms_form.php

// Handle form submit (demo only)
$savedTitle = '';
$savedType  = '';
$savedDesc  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $savedTitle = $_POST['title'] ?? '';
    $savedType  = $_POST['qtype'] ?? '';
    $savedDesc  = $_POST['description'] ?? '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Add Service Quotation Terms & Conditions</title>

    <!-- TinyMCE CDN -->
    <script src="https://cdn.tiny.cloud/1/fl2g0gmj4661gbfkpy7k1o0wbcye54xmhlnvz4lhnlsv8r2d/tinymce/6/tinymce.min.js" referrerpolicy="origin"></script>

    <script>
        tinymce.init({
            selector: 'textarea.rich-editor',
            height: 400,
            menubar: true,
            plugins: [
                'advlist autolink lists link image charmap print preview anchor',
                'searchreplace visualblocks code fullscreen',
                'insertdatetime media table paste help wordcount'
            ],
            toolbar:
                'undo redo | formatselect | ' +
                'bold italic underline forecolor backcolor | alignleft aligncenter ' +
                'alignright alignjustify | bullist numlist outdent indent | ' +
                'table | removeformat | code | help',
            toolbar_mode: 'wrap',
            branding: false
        });
    </script>

    <!-- Basic styling (Bootstrap-like layout only) -->
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            margin: 0;
        }
        .topbar {
            background: #0a4f8a;
            color: #fff;
            padding: 10px 15px;
            font-size: 18px;
            font-weight: 600;
        }
        .page-wrap {
            padding: 20px;
        }
        .card {
            background: #fff;
            border-radius: 4px;
            border: 1px solid #d2d6de;
            margin-bottom: 20px;
        }
        .card-header {
            background: #3c8dbc;
            color: #fff;
            padding: 10px 15px;
            font-weight: 600;
            border-bottom: 1px solid #367fa9;
        }
        .card-body {
            padding: 15px;
        }
        .form-row {
            display: flex;
            flex-wrap: wrap;
            margin-bottom: 15px;
        }
        .form-group {
            flex: 1 1 32%;
            min-width: 260px;
            padding-right: 15px;
            box-sizing: border-box;
        }
        label {
            display: block;
            font-weight: 600;
            margin-bottom: 5px;
        }
        input[type="text"],
        input[type="date"],
        select {
            width: 100%;
            padding: 6px 8px;
            border: 1px solid #d2d6de;
            border-radius: 3px;
            box-sizing: border-box;
        }
        .btn-bar {
            margin-top: 15px;
        }
        .btn {
            border: none;
            border-radius: 3px;
            padding: 6px 12px;
            cursor: pointer;
            font-size: 14px;
        }
        .btn-primary {
            background: #337ab7;
            color: #fff;
        }
        .btn-default {
            background: #f4f4f4;
            color: #444;
            border: 1px solid #ddd;
        }
        .result-box {
            margin-top: 20px;
            padding: 10px 15px;
            background: #fff;
            border: 1px solid #d2d6de;
            border-radius: 4px;
        }
        .result-box h3 {
            margin-top: 0;
        }
        pre {
            white-space: pre-wrap;
            word-wrap: break-word;
        }
    </style>
</head>
<body>

<div class="topbar">ERP AGCM – Demo</div>

<div class="page-wrap">
    <div class="card">
        <div class="card-header">Add Service Quotation Terms &amp; Conditions</div>
        <div class="card-body">
            <form method="post">
                <div class="form-row">
                    <div class="form-group">
                        <label for="date">Date</label>
                        <input type="date" id="date" name="date"
                               value="<?php echo htmlspecialchars(date('Y-m-d')); ?>">
                    </div>

                    <div class="form-group">
                        <label for="title">Title *</label>
                        <input type="text" id="title" name="title"
                               value="<?php echo htmlspecialchars($savedTitle); ?>">
                    </div>

                    <div class="form-group">
                        <label for="qtype">Select Service Quotation Terms and Conditions Type</label>
                        <select id="qtype" name="qtype">
                            <option value="">-- Select --</option>
                            <option value="COMMERCIAL" <?php echo ($savedType === 'COMMERCIAL') ? 'selected' : ''; ?>>COMMERCIAL</option>
                            <option value="TECHNICAL"  <?php echo ($savedType === 'TECHNICAL')  ? 'selected' : ''; ?>>TECHNICAL</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex: 1 1 100%; padding-right: 0;">
                        <label for="description">Description</label>
                        <textarea id="description"
                                  name="description"
                                  class="rich-editor"><?php echo htmlspecialchars($savedDesc); ?></textarea>
                    </div>
                </div>

                <div class="btn-bar">
                    <button type="submit" class="btn btn-primary">Save</button>
                    <button type="reset" class="btn btn-default">Reset</button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
        <div class="result-box">
            <h3>Submitted Data (for testing)</h3>
            <p><strong>Title:</strong> <?php echo htmlspecialchars($savedTitle); ?></p>
            <p><strong>Type:</strong> <?php echo htmlspecialchars($savedType); ?></p>
            <p><strong>Description (raw HTML):</strong></p>
            <pre><?php echo htmlspecialchars($savedDesc); ?></pre>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
