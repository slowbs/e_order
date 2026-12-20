import { formatThaiDate, typeToThai } from './date.js';

const FONT_NAME = 'TH Sarabun New';
const FONT_SIZE = 16;

const THIN_BORDER = {
  top: { style: 'thin', color: { argb: 'FF000000' } },
  left: { style: 'thin', color: { argb: 'FF000000' } },
  bottom: { style: 'thin', color: { argb: 'FF000000' } },
  right: { style: 'thin', color: { argb: 'FF000000' } },
};

const TEMPLATE_BY_TYPE = {
  TOR: {
    process:
      'รับผิดชอบจัดทำรายละเอียดคุณลักษณะเฉพาะครุภัณฑ์และราคากลาง ให้เป็นไปตามพระราชบัญญัติการจัดซื้อจัดจ้างและการบริหารพัสดุภาครัฐ พ.ศ. 2560 และระเบียบกระทรวงการคลังว่าด้วยการจัดซื้อจัดจ้างและบริหารพัสดุภาครัฐ พ.ศ. 2560',
    benefit:
      'ได้เรียนรู้การกำหนดคุณลักษณะ ข้อปฏิบัติตามระเบียบกระทรวงการคลังว่าด้วยการจัดซื้อจัดจ้าง และเพื่อให้การดำเนินงานเป็นไปอย่างถูกต้อง',
  },
  Evaluation: {
    process:
      'รับผิดชอบการพิจารณาผลการประกวดราคาอิเล็กทรอนิกส์ให้เป็นไปตามพระราชบัญญัติการจัดซื้อจัดจ้างและการบริหารพัสดุภาครัฐ พ.ศ. 2560 และตามระเบียบกระทรวงการคลังว่าด้วยการจัดซื้อจัดจ้างและบริหารพัสดุภาครัฐ พ.ศ. 2560',
    benefit:
      'ได้เรียนรู้การพิจารณาผล ข้อปฏิบัติตามระเบียบกระทรวงการคลังว่าด้วยการจัดซื้อจัดจ้าง และเพื่อให้การดำเนินงานเป็นไปอย่างถูกต้อง',
  },
  Inspection: {
    process:
      'รับผิดชอบตรวจรับพัสดุให้เป็นไปตามพระราชบัญญัติการจัดซื้อจัดจ้างและการบริหารพัสดุภาครัฐ พ.ศ. 2560 และตามระเบียบกระทรวงการคลังว่าด้วยการจัดซื้อจัดจ้างและบริหารพัสดุภาครัฐ พ.ศ. 2560',
    benefit:
      'ได้เรียนรู้การตรวจรับตามระเบียบกระทรวงการคลังว่าด้วยการจัดซื้อจัดจ้าง และเพื่อให้การดำเนินงานเป็นไปอย่างถูกต้อง',
  },
};

const COL_WIDTHS = {
  A: 9,
  B: 38,
  C: 16,
  D: 36,
  E: 13,
  F: 13,
  G: 28,
};

function buildItemDescription(row) {
  const prefix = row.details ? `${row.details} ` : '';
  return `${prefix}ตาม${row.document_type || ''}เลขที่ ${row.command_number || ''} ลงวันที่ ${formatThaiDate(row.date_received)}`;
}

// Count visible Thai characters (ignoring combining vowels/tone marks) to estimate wrapped lines.
function countVisibleLength(text) {
  return String(text || '').replace(/[\u0E31\u0E34-\u0E3A\u0E47-\u0E4E]/g, '').length;
}

function estimateRowHeight(items) {
  let maxLines = 1;
  for (const { text, colWidth } of items) {
    if (!text) continue;
    const paragraphs = String(text).split(/\r?\n/);
    // Rough average characters per width unit for TH Sarabun New 16pt
    const charsPerLine = Math.max(8, Math.floor(colWidth * 1.15));
    let lines = 0;
    for (const p of paragraphs) {
      lines += Math.max(1, Math.ceil(countVisibleLength(p) / charsPerLine));
    }
    if (lines > maxLines) maxLines = lines;
  }
  return Math.max(40, maxLines * 22 + 12);
}

function buildFileName(filters = {}) {
  const parts = ['รายงานผลการประเมิน'];
  if (filters.fiscal_year) parts.push(`ปี${filters.fiscal_year}`);
  if (filters.fiscal_half === 'first_half') parts.push('รอบ1');
  else if (filters.fiscal_half === 'second_half') parts.push('รอบ2');
  if (filters.type) parts.push(typeToThai(filters.type));
  return `${parts.join('_')}.xlsx`;
}

export async function exportEvaluationExcel(rows, filters = {}) {
  const ExcelJSModule = await import('exceljs');
  const ExcelJS = ExcelJSModule.default || ExcelJSModule;

  const workbook = new ExcelJS.Workbook();
  workbook.creator = 'E-Order';
  workbook.created = new Date();

  const sheet = workbook.addWorksheet('ผลการประเมิน', {
    pageSetup: {
      orientation: 'landscape',
      paperSize: 9, // A4
      fitToPage: true,
      fitToWidth: 1,
      fitToHeight: 0,
      printTitlesRow: '1:3',
    },
  });

  // Set column widths
  Object.entries(COL_WIDTHS).forEach(([col, width], idx) => {
    sheet.getColumn(idx + 1).width = width;
  });

  // --- Header rows (Rows 1–3) ---
  sheet.mergeCells('A1:A3');
  sheet.mergeCells('B1:B3');
  sheet.mergeCells('C1:C3');
  sheet.mergeCells('D1:D3');
  sheet.mergeCells('E1:F1');
  sheet.mergeCells('E2:E3');
  sheet.mergeCells('F2:F3');
  sheet.mergeCells('G1:G3');

  sheet.getCell('A1').value = 'ลำดับที่';
  sheet.getCell('B1').value = 'ชื่อโครงการ/กิจกรรม/งาน';
  sheet.getCell('C1').value = 'งบประมาณ';
  sheet.getCell('D1').value = 'ขั้นตอนการดำเนินงาน / ปัญหาและอุปสรรค';
  sheet.getCell('E1').value = 'ผลการดำเนินงาน';
  sheet.getCell('E2').value = 'ดำเนินการ\nแล้วเสร็จ';
  sheet.getCell('F2').value = 'อยู่ระหว่าง\nดำเนินการ';
  sheet.getCell('G1').value = 'ประโยชน์ที่ได้รับ';

  for (let r = 1; r <= 3; r++) {
    sheet.getRow(r).height = 26;
    for (let c = 1; c <= 7; c++) {
      const cell = sheet.getCell(r, c);
      cell.font = { name: FONT_NAME, size: FONT_SIZE, bold: true };
      cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
      cell.border = THIN_BORDER;
    }
  }

  // --- Data rows (starting at Row 4) ---
  rows.forEach((row, index) => {
    const rowNum = 4 + index;
    const description = buildItemDescription(row);
    const template = TEMPLATE_BY_TYPE[row.type] || { process: '', benefit: '' };

    const excelRow = sheet.getRow(rowNum);
    excelRow.height = estimateRowHeight([
      { text: description, colWidth: COL_WIDTHS.B },
      { text: template.process, colWidth: COL_WIDTHS.D },
      { text: template.benefit, colWidth: COL_WIDTHS.G },
    ]);

    // A: ลำดับที่
    const cellA = sheet.getCell(rowNum, 1);
    cellA.value = index + 1;
    cellA.font = { name: FONT_NAME, size: FONT_SIZE };
    cellA.alignment = { horizontal: 'center', vertical: 'top' };
    cellA.border = THIN_BORDER;

    // B: ชื่อโครงการ/กิจกรรม/งาน
    const cellB = sheet.getCell(rowNum, 2);
    cellB.value = description;
    cellB.font = { name: FONT_NAME, size: FONT_SIZE };
    cellB.alignment = { horizontal: 'left', vertical: 'top', wrapText: true };
    cellB.border = THIN_BORDER;

    // C: งบประมาณ (numeric so Excel SUM() works)
    const cellC = sheet.getCell(rowNum, 3);
    const hasBudget = row.budget !== null && row.budget !== undefined && row.budget !== '' && !isNaN(Number(row.budget));
    if (hasBudget) {
      const numericBudget = Number(row.budget);
      cellC.value = numericBudget;
      cellC.numFmt = Number.isInteger(numericBudget) ? '#,##0' : '#,##0.00';
    } else {
      cellC.value = '';
    }
    cellC.font = { name: FONT_NAME, size: FONT_SIZE };
    cellC.alignment = { horizontal: 'right', vertical: 'top' };
    cellC.border = THIN_BORDER;

    // D: ขั้นตอนการดำเนินงาน / ปัญหาและอุปสรรค
    const cellD = sheet.getCell(rowNum, 4);
    cellD.value = template.process;
    cellD.font = { name: FONT_NAME, size: FONT_SIZE };
    cellD.alignment = { horizontal: 'left', vertical: 'top', wrapText: true };
    cellD.border = THIN_BORDER;

    // E & F: ผลการดำเนินงาน
    const cellE = sheet.getCell(rowNum, 5);
    const cellF = sheet.getCell(rowNum, 6);
    if (row.status === 'Cancelled') {
      sheet.mergeCells(rowNum, 5, rowNum, 6);
      cellE.value = 'ยกเลิก';
      cellE.font = { name: FONT_NAME, size: FONT_SIZE };
      cellE.alignment = { horizontal: 'center', vertical: 'middle' };
      cellE.border = THIN_BORDER;
      cellF.border = THIN_BORDER;
    } else {
      cellE.value = row.status === 'Completed' ? '✓' : '';
      cellF.value = row.status === 'In Progress' ? '✓' : '';
      cellE.font = { name: FONT_NAME, size: FONT_SIZE };
      cellF.font = { name: FONT_NAME, size: FONT_SIZE };
      cellE.alignment = { horizontal: 'center', vertical: 'middle' };
      cellF.alignment = { horizontal: 'center', vertical: 'middle' };
      cellE.border = THIN_BORDER;
      cellF.border = THIN_BORDER;
    }

    // G: ประโยชน์ที่ได้รับ
    const cellG = sheet.getCell(rowNum, 7);
    cellG.value = template.benefit;
    cellG.font = { name: FONT_NAME, size: FONT_SIZE };
    cellG.alignment = { horizontal: 'left', vertical: 'top', wrapText: true };
    cellG.border = THIN_BORDER;
  });

  // Trigger browser download
  const buffer = await workbook.xlsx.writeBuffer();
  const blob = new Blob([buffer], {
    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = buildFileName(filters);
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}
