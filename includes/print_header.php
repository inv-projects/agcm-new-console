<?php
/* ===============================
   PRINT HEADER – AGCM
   =============================== */
?>

<style>
/* HEADER TABLE */
.print-header-table {
    width: 100%;
    border-collapse: collapse;
}

.print-header-table td {
    vertical-align: top;
}

/* LOGO */
.print-logo {
    width: 80px;
}

/* COMPANY NAME */
.company-name {
    font-size: 16px;
    font-weight: bold;
    text-align: center;
}

/* HEADER SMALL TEXT */
.header-text {
    font-size: 12px;
    text-align: center;
}

/* GSTIN STRIP */
.header-strip {
    width: 100%;
    border-collapse: collapse;
    margin-top: 6px;
    font-size: 12px;
}
</style>

<!-- ================= HEADER ================= -->
<table class="print-header-table">
<tr>
    <!-- LOGO -->
    <td width="15%">
        <img src="/assets/akashganga.jpeg" class="print-logo">
    </td>

    <!-- COMPANY DETAILS -->
    <td width="70%" class="header-text">
        <div class="company-name">
            AKASHGANGA CONSTRUCTIONAL MACHINES PVT. LTD
        </div>

        <div>
            Reg.Off: Plot No.D-4, Old MIDC, Satara-415004,
            Branch: Plot No.H-38, Old MIDC, Satara-415004
        </div>

        <div>
            M.S, INDIA CIN:29248MH1989PTCC54786.
        </div>
    </td>

    <!-- EMPTY RIGHT (SPACE) -->
    <td width="15%"></td>
</tr>
</table>

<!-- ================= GSTIN / PHONE / STATE ================= -->
<table class="header-strip">
<tr>
    <td style="width:33%; text-align:left;">
        <strong>GSTIN NO.:</strong> 27AAFCA9377C1ZJ
    </td>

    <td style="width:34%; text-align:center;">
        <strong>Phone :</strong> 02162-247132 / 33
        &nbsp;/&nbsp;
        <strong>Email :</strong> purchase@akashganga.net
    </td>

    <td style="width:33%; text-align:right;">
        <strong>State Code :</strong> 27 Maharashtra
    </td>
</tr>
</table>
