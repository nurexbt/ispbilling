package com.linkoisp.portal

import android.text.Html
import org.json.JSONObject
import java.io.ByteArrayOutputStream
import java.text.DecimalFormat
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

data class PosReceiptDocument(
    val companyName: String,
    val subtitleLines: List<String>,
    val docTitle: String,
    val docNumber: String,
    val metaLines: List<String>,
    val metaPairs: List<Pair<String, String>>,
    val sections: List<List<Pair<String, String>>>,
    val boldLabels: Set<String> = emptySet(),
    val footerLines: List<String> = listOf("*** Thank You ***", "Linko ISP Mobile POS")
)

object EscPosFormatter {
    private val ESC_INIT = byteArrayOf(0x1B, 0x40)
    private val ALIGN_LEFT = byteArrayOf(0x1B, 0x61, 0x00)
    private val ALIGN_CENTER = byteArrayOf(0x1B, 0x61, 0x01)
    private val BOLD_ON = byteArrayOf(0x1B, 0x45, 0x01)
    private val BOLD_OFF = byteArrayOf(0x1B, 0x45, 0x00)
    private val SIZE_NORMAL = byteArrayOf(0x1D, 0x21, 0x00)
    private val SIZE_DOUBLE_H = byteArrayOf(0x1D, 0x21, 0x01)
    private val FEED_AND_CUT = byteArrayOf(0x1B, 0x64, 0x04, 0x1D, 0x56, 0x42, 0x00)

    private val moneyFmt = DecimalFormat("#,##0.00")

    fun buildFromPosJson(json: JSONObject, cols: Int): ByteArray {
        val companyName = json.optString("company_name", "Linko ISP").ifBlank { "Linko ISP" }
        val contact = listOf(
            json.optString("company_email", ""),
            json.optString("company_phone", "")
        ).filter { it.isNotBlank() }.joinToString(", ")
        val addr = json.optString("company_address", "")
        val subtitles = listOf(contact, addr).filter { it.isNotBlank() }

        val docType = json.optString("doc_type", "RECEIPT")
        val docNumber = json.optString("doc_number", "")
        val dateStr = json.optString("date", "")
        val custName = json.optString("customer_name", "")
        val custUser = json.optString("customer_username", "")
        val itemLabel = json.optString("item_label", "")
        val payMethod = json.optString("payment_method", "")
        val processedBy = json.optString("processed_by", "System")

        val amount = json.optDouble("amount", 0.0)
        val discount = json.optDouble("discount", 0.0)
        val paid = json.optDouble("paid_amount", 0.0)
        val due = json.optDouble("due_amount", 0.0)

        val metaLines = if (dateStr.isNotBlank()) listOf("Date: $dateStr") else emptyList()
        val metaPairs = if (custName.isNotBlank() || custUser.isNotBlank()) {
            listOf(custName to custUser)
        } else {
            emptyList()
        }

        val itemSection = if (itemLabel.isNotBlank()) {
            listOf(itemLabel to ("Tk " + moneyFmt.format(amount)))
        } else {
            emptyList()
        }

        val totals = mutableListOf<Pair<String, String>>()
        if (payMethod.isNotBlank()) totals.add("Method:" to payMethod)
        if (docType == "INVOICE") {
            totals.add("Total:" to ("Tk " + moneyFmt.format(amount)))
            if (discount > 0.0) totals.add("Discount:" to ("Tk " + moneyFmt.format(discount)))
            totals.add("Paid:" to ("Tk " + moneyFmt.format(paid)))
            totals.add("Due:" to ("Tk " + moneyFmt.format(due)))
        } else {
            if (discount > 0.0) totals.add("Discount:" to ("Tk " + moneyFmt.format(discount)))
            totals.add("Total Paid:" to ("Tk " + moneyFmt.format(paid)))
        }

        val sections = listOf(itemSection, totals).filter { it.isNotEmpty() }

        val doc = PosReceiptDocument(
            companyName = companyName,
            subtitleLines = subtitles,
            docTitle = docType,
            docNumber = docNumber,
            metaLines = metaLines,
            metaPairs = metaPairs,
            sections = sections,
            boldLabels = setOf("Due:", "Total Paid:"),
            footerLines = listOf("*** Thank You ***", "Processed By: $processedBy", "Linko ISP Mobile POS")
        )
        return buildFromDocument(doc, cols)
    }

    fun buildFromHtml(html: String, sourceUrl: String, cols: Int): ByteArray {
        val doc = parseHtmlReceipt(html, sourceUrl)
        return buildFromDocument(doc, cols)
    }

    private fun buildFromDocument(doc: PosReceiptDocument, cols: Int): ByteArray {
        val out = ByteArrayOutputStream()
        val line = "-".repeat(cols)

        out.write(ESC_INIT)

        // Company Header
        out.write(ALIGN_CENTER)
        out.write(BOLD_ON)
        out.write(SIZE_DOUBLE_H)
        writeWrappedCentered(out, sanitize(doc.companyName).ifBlank { "Linko ISP" }, cols)
        out.write(SIZE_NORMAL)
        out.write(BOLD_OFF)
        doc.subtitleLines.map { sanitize(it) }.filter { it.isNotEmpty() }.forEach {
            writeWrappedCentered(out, it, cols)
        }
        writeLine(out, line)

        // Document Header
        out.write(BOLD_ON)
        writeWrappedCentered(out, sanitize(doc.docTitle).ifBlank { "RECEIPT" }, cols)
        out.write(BOLD_OFF)
        if (doc.docNumber.isNotBlank()) {
            writeWrappedCentered(out, sanitize(doc.docNumber), cols)
        }
        writeLine(out, line)

        // Metadata
        out.write(ALIGN_LEFT)
        doc.metaLines.map { sanitize(it) }.filter { it.isNotEmpty() }.forEach {
            writeWrappedLeft(out, it, cols)
        }
        doc.metaPairs.forEach { (left, right) ->
            writeLine(out, formatPair(left, right, cols))
        }
        if (doc.metaLines.isNotEmpty() || doc.metaPairs.isNotEmpty()) {
            writeLine(out, line)
        }

        // Line-item & Total Sections
        doc.sections.filter { it.isNotEmpty() }.forEach { section ->
            section.forEach { (left, right) ->
                val isBold = doc.boldLabels.contains(left.trim())
                if (isBold) out.write(BOLD_ON)
                if (right.isBlank()) {
                    writeWrappedLeft(out, sanitize(left), cols)
                } else {
                    writeLine(out, formatPair(left, right, cols))
                }
                if (isBold) out.write(BOLD_OFF)
            }
            writeLine(out, line)
        }

        // Footer
        out.write(ALIGN_CENTER)
        doc.footerLines.map { sanitize(it) }.filter { it.isNotEmpty() }.forEach {
            writeWrappedCentered(out, it, cols)
        }
        out.write(FEED_AND_CUT)

        return out.toByteArray()
    }

    fun buildTestReceipt(printerName: String, cols: Int): ByteArray {
        val doc = PosReceiptDocument(
            companyName = "LINKO ISP",
            subtitleLines = listOf("Bluetooth POS Printer Test"),
            docTitle = "PRINTER STATUS",
            docNumber = SimpleDateFormat("dd MMM yyyy, hh:mm a", Locale.getDefault()).format(Date()),
            metaLines = emptyList(),
            metaPairs = emptyList(),
            sections = listOf(
                listOf(
                    "Printer:" to sanitize(printerName),
                    "Width:" to if (cols == 48) "80mm (48c)" else "58mm (32c)"
                )
            ),
            footerLines = listOf("READY FOR POS PRINTING")
        )
        return buildFromDocument(doc, cols)
    }

    private fun parseHtmlReceipt(rawHtml: String, sourceUrl: String): PosReceiptDocument {
        val cleanHtml = rawHtml
            .replace(Regex("<script[\\s\\S]*?</script>", RegexOption.IGNORE_CASE), "")
            .replace(Regex("<style[\\s\\S]*?</style>", RegexOption.IGNORE_CASE), "")

        // Detect session expiry or backend record error before parsing
        val lowerHtml = cleanHtml.lowercase()
        if ((lowerHtml.contains("<form") && lowerHtml.contains("password")) || lowerHtml.contains("login.php")) {
            throw IllegalStateException("Session expired. Please log in again.")
        }
        val plainAll = decodeHtmlText(cleanHtml)
        if (plainAll.length < 180 && (
                plainAll.contains("Invoice not found", ignoreCase = true) ||
                    plainAll.contains("Payment record not found", ignoreCase = true) ||
                    plainAll.contains("Handover record not found", ignoreCase = true) ||
                    plainAll.contains("Invalid ID", ignoreCase = true) ||
                    plainAll.contains("Invalid Handover ID", ignoreCase = true)
                )
        ) {
            throw IllegalStateException(plainAll.lineSequence().firstOrNull { it.isNotBlank() } ?: "Record not found")
        }

        val lowerUrl = sourceUrl.lowercase()

        // 1. Handover Receipt (print_handover_receipt.php)
        if (lowerUrl.contains("print_handover_receipt") || cleanHtml.contains("receipt-container")) {
            return parseHandoverHtml(cleanHtml)
        }

        // 2. POS Invoice / Receipt HTML (print_invoice.php / print_receipt.php)
        if (cleanHtml.contains("container-pos")) {
            return parsePosSlipHtml(cleanHtml, lowerUrl)
        }

        // 3. General A4 Invoice / Receipt HTML fallback
        if (cleanHtml.contains("container-general")) {
            return parseGeneralSlipHtml(cleanHtml, lowerUrl)
        }

        // 4. Generic readable lines fallback
        val lines = plainAll.lines()
            .map { it.trim() }
            .filter { it.isNotEmpty() && !it.equals("Print Receipt", ignoreCase = true) }
        if (lines.isEmpty()) {
            throw IllegalStateException("Empty printable document")
        }
        return PosReceiptDocument(
            companyName = lines.firstOrNull() ?: "Linko ISP",
            subtitleLines = emptyList(),
            docTitle = if (lowerUrl.contains("receipt")) "PAYMENT RECEIPT" else "INVOICE",
            docNumber = "",
            metaLines = emptyList(),
            metaPairs = emptyList(),
            sections = listOf(lines.drop(1).map { it to "" }),
            footerLines = listOf("Linko ISP Mobile POS")
        )
    }

    private fun parsePosSlipHtml(html: String, lowerUrl: String): PosReceiptDocument {
        // Header block: <div class="text-center mb-2">...</div>
        var companyName = "Linko ISP"
        val subtitles = mutableListOf<String>()
        val headerMatch = Regex(
            "<div[^>]*class=\"[^\"]*text-center mb-2[^\"]*\"[^>]*>([\\s\\S]*?)</div>\\s*<div[^>]*class=\"[^\"]*border-bottom mb-2 text-center",
            RegexOption.IGNORE_CASE
        ).find(html)
        if (headerMatch != null) {
            val innerDivs = Regex("<div[^>]*>([\\s\\S]*?)</div>", RegexOption.IGNORE_CASE)
                .findAll(headerMatch.groupValues[1])
                .map { decodeHtmlText(it.groupValues[1]) }
                .filter { it.isNotBlank() }
                .toList()
            if (innerDivs.isNotEmpty()) {
                companyName = innerDivs[0]
                subtitles.addAll(innerDivs.drop(1))
            }
        }

        // Document title + number
        var docTitle = if (lowerUrl.contains("receipt")) "PAYMENT RECEIPT" else "INVOICE"
        var docNumber = ""
        val docMatch = Regex(
            "<div[^>]*class=\"[^\"]*border-bottom mb-2 text-center[^\"]*\"[^>]*>\\s*<div[^>]*>([\\s\\S]*?)</div>([\\s\\S]*?)</div>",
            RegexOption.IGNORE_CASE
        ).find(html)
        if (docMatch != null) {
            docTitle = decodeHtmlText(docMatch.groupValues[1]).ifBlank { docTitle }
            docNumber = decodeHtmlText(docMatch.groupValues[2])
        }

        // Date + Customer Name + Username
        val dateStr = Regex("<strong>\\s*Date:\\s*</strong>([\\s\\S]*?)</div>", RegexOption.IGNORE_CASE)
            .find(html)?.let { decodeHtmlText(it.groupValues[1]) }.orEmpty()
        val metaLines = if (dateStr.isNotBlank()) listOf("Date: $dateStr") else emptyList()

        val metaPairs = mutableListOf<Pair<String, String>>()
        val custMatch = Regex(
            "justify-content:\\s*space-between[^>]*>\\s*<span[^>]*>([\\s\\S]*?)</span>\\s*<span[^>]*>([\\s\\S]*?)</span>",
            RegexOption.IGNORE_CASE
        ).find(html)
        if (custMatch != null) {
            metaPairs.add(decodeHtmlText(custMatch.groupValues[1]) to decodeHtmlText(custMatch.groupValues[2]))
        }

        // Each <table class="pos-table ..."> becomes a receipt section
        val sections = extractTableSections(html)

        val processedBy = Regex("Processed By:\\s*(?:<[^>]+>)*([^<\\r\\n]+)", RegexOption.IGNORE_CASE)
            .find(html)?.let { decodeHtmlText(it.groupValues[1]) } ?: "System"

        return PosReceiptDocument(
            companyName = companyName,
            subtitleLines = subtitles,
            docTitle = docTitle,
            docNumber = docNumber,
            metaLines = metaLines,
            metaPairs = metaPairs,
            sections = sections,
            boldLabels = setOf("Due:", "Total Paid:"),
            footerLines = listOf("*** Thank You ***", "Processed By: $processedBy", "Linko ISP Mobile POS")
        )
    }

    private fun parseGeneralSlipHtml(html: String, lowerUrl: String): PosReceiptDocument {
        val companyName = Regex("<h2[^>]*>([\\s\\S]*?)</h2>", RegexOption.IGNORE_CASE)
            .find(html)?.let { decodeHtmlText(it.groupValues[1]) } ?: "Linko ISP"
        val docTitle = Regex("<h1[^>]*>([\\s\\S]*?)</h1>", RegexOption.IGNORE_CASE)
            .find(html)?.let { decodeHtmlText(it.groupValues[1]).uppercase(Locale.getDefault()) }
            ?: if (lowerUrl.contains("receipt")) "PAYMENT RECEIPT" else "INVOICE"

        val docNumber = Regex("<strong>\\s*(?:Invoice|Receipt)\\s*#:\\s*</strong>([^<\\r\\n]+)", RegexOption.IGNORE_CASE)
            .find(html)?.let { decodeHtmlText(it.groupValues[1]) }.orEmpty()
        val dateStr = Regex("<strong>\\s*Date:\\s*</strong>([^<\\r\\n]+)", RegexOption.IGNORE_CASE)
            .find(html)?.let { decodeHtmlText(it.groupValues[1]) }.orEmpty()

        val custMatch = Regex("<p[^>]*>\\s*<strong>([\\s\\S]*?)</strong>\\s*\\(([^)]*)\\)", RegexOption.IGNORE_CASE)
            .find(html)
        val metaPairs = if (custMatch != null) {
            listOf(decodeHtmlText(custMatch.groupValues[1]) to decodeHtmlText(custMatch.groupValues[2]))
        } else {
            emptyList()
        }

        val sections = extractTableSections(html)
        val processedBy = Regex("Processed By:\\s*(?:<[^>]+>)*([^<\\r\\n]+)", RegexOption.IGNORE_CASE)
            .find(html)?.let { decodeHtmlText(it.groupValues[1]) } ?: "System"

        return PosReceiptDocument(
            companyName = companyName,
            subtitleLines = emptyList(),
            docTitle = docTitle,
            docNumber = docNumber,
            metaLines = if (dateStr.isNotBlank()) listOf("Date: $dateStr") else emptyList(),
            metaPairs = metaPairs,
            sections = sections,
            boldLabels = setOf("Due Amount:", "Amount Paid:", "Total Paid:"),
            footerLines = listOf("*** Thank You ***", "Processed By: $processedBy", "Linko ISP Mobile POS")
        )
    }

    private fun parseHandoverHtml(html: String): PosReceiptDocument {
        val companyName = Regex("<h1[^>]*>([\\s\\S]*?)</h1>", RegexOption.IGNORE_CASE)
            .find(html)?.let { decodeHtmlText(it.groupValues[1]) } ?: "Linko ISP"
        val docTitle = Regex("<h2[^>]*>([\\s\\S]*?)</h2>", RegexOption.IGNORE_CASE)
            .find(html)?.let { decodeHtmlText(it.groupValues[1]).uppercase(Locale.getDefault()) } ?: "HANDOVER RECEIPT"
        val docNumber = Regex("Receipt ID:\\s*([^<\\r\\n]+)", RegexOption.IGNORE_CASE)
            .find(html)?.let { decodeHtmlText(it.groupValues[1]) }.orEmpty()

        val subtitles = Regex("<div[^>]*class=\"receipt-header\"[^>]*>[\\s\\S]*?</h1>([\\s\\S]*?)<h2", RegexOption.IGNORE_CASE)
            .find(html)?.let { match ->
                Regex("<p[^>]*>([\\s\\S]*?)</p>", RegexOption.IGNORE_CASE)
                    .findAll(match.groupValues[1])
                    .map { decodeHtmlText(it.groupValues[1]) }
                    .filter { it.isNotBlank() }
                    .toList()
            } ?: emptyList()

        val details = Regex(
            "<div[^>]*class=\"detail-row\"[^>]*>[\\s\\S]*?<span[^>]*class=\"detail-label\"[^>]*>([\\s\\S]*?)</span>[\\s\\S]*?<span[^>]*class=\"detail-value\"[^>]*>([\\s\\S]*?)</span>",
            RegexOption.IGNORE_CASE
        ).findAll(html).map {
            decodeHtmlText(it.groupValues[1]) + ":" to decodeHtmlText(it.groupValues[2])
        }.toList()

        val amountPair = Regex(
            "<div[^>]*class=\"amount-row\"[^>]*>[\\s\\S]*?<span[^>]*class=\"amount-label\"[^>]*>([\\s\\S]*?)</span>[\\s\\S]*?<span[^>]*class=\"amount-value\"[^>]*>([\\s\\S]*?)</span>",
            RegexOption.IGNORE_CASE
        ).find(html)?.let {
            listOf(decodeHtmlText(it.groupValues[1]) + ":" to decodeHtmlText(it.groupValues[2]))
        } ?: emptyList()

        val footer = Regex("<div[^>]*class=\"receipt-footer\"[^>]*>([\\s\\S]*?)</div>", RegexOption.IGNORE_CASE)
            .find(html)?.let { decodeHtmlText(it.groupValues[1]) }.orEmpty()

        return PosReceiptDocument(
            companyName = companyName,
            subtitleLines = subtitles,
            docTitle = docTitle,
            docNumber = docNumber,
            metaLines = emptyList(),
            metaPairs = emptyList(),
            sections = listOf(details, amountPair).filter { it.isNotEmpty() },
            boldLabels = setOf("Total Amount:"),
            footerLines = listOf("*** Thank You ***", footer, "Linko ISP Mobile POS").filter { it.isNotBlank() }
        )
    }

    private fun extractTableSections(html: String): List<List<Pair<String, String>>> {
        val sections = mutableListOf<List<Pair<String, String>>>()
        val tableRegex = Regex("<table[^>]*>([\\s\\S]*?)</table>", RegexOption.IGNORE_CASE)
        val trRegex = Regex("<tr[^>]*>([\\s\\S]*?)</tr>", RegexOption.IGNORE_CASE)
        val tdRegex = Regex("<t[dh][^>]*>([\\s\\S]*?)</t[dh]>", RegexOption.IGNORE_CASE)

        tableRegex.findAll(html).forEach { tableMatch ->
            val rows = mutableListOf<Pair<String, String>>()
            val tableBody = tableMatch.groupValues[1]
            // Skip thead header row if present by stripping thead
            val withoutThead = tableBody.replace(Regex("<thead[\\s\\S]*?</thead>", RegexOption.IGNORE_CASE), "")
            trRegex.findAll(withoutThead).forEach { trMatch ->
                val cells = tdRegex.findAll(trMatch.groupValues[1])
                    .map { decodeHtmlText(it.groupValues[1]) }
                    .toList()
                when {
                    cells.size == 2 -> rows.add(cells[0] to cells[1])
                    cells.size >= 3 -> {
                        rows.add(cells[0] to cells.last())
                        if (cells[1].isNotBlank() && !cells[0].contains("Discount", ignoreCase = true)) {
                            rows.add("Method:" to cells[1])
                        }
                    }
                    cells.size == 1 && cells[0].isNotBlank() -> rows.add(cells[0] to "")
                }
            }
            if (rows.isNotEmpty()) sections.add(rows)
        }
        return sections
    }

    private fun decodeHtmlText(raw: String): String {
        val normalized = raw
            .replace(Regex("<br\\s*/?>", RegexOption.IGNORE_CASE), " ")
            .replace(Regex("</?(?:div|p|span|strong|b|small|i|em)[^>]*>", RegexOption.IGNORE_CASE), " ")
            .replace(Regex("<[^>]+>"), "")
        val unescaped = Html.fromHtml(normalized, Html.FROM_HTML_MODE_LEGACY).toString()
        return unescaped.replace(Regex("\\s+"), " ").trim()
    }

    private fun writeLine(out: ByteArrayOutputStream, text: String) {
        out.write((text + "\n").toByteArray(Charsets.US_ASCII))
    }

    private fun writeWrappedCentered(out: ByteArrayOutputStream, text: String, cols: Int) {
        writeWrapped(out, text, cols)
    }

    private fun writeWrappedLeft(out: ByteArrayOutputStream, text: String, cols: Int) {
        writeWrapped(out, text, cols)
    }

    private fun writeWrapped(out: ByteArrayOutputStream, text: String, cols: Int) {
        var remaining = text
        while (remaining.length > cols) {
            writeLine(out, remaining.substring(0, cols))
            remaining = remaining.substring(cols)
        }
        if (remaining.isNotEmpty()) {
            writeLine(out, remaining)
        }
    }

    private fun formatPair(left: String, right: String, cols: Int): String {
        val cleanLeft = sanitize(left)
        val cleanRight = sanitize(right)
        if (cleanRight.isEmpty()) return cleanLeft.take(cols)
        val space = cols - cleanLeft.length - cleanRight.length
        return if (space >= 1) {
            cleanLeft + " ".repeat(space) + cleanRight
        } else {
            val maxLeft = (cols - cleanRight.length - 1).coerceAtLeast(1)
            cleanLeft.take(maxLeft) + " " + cleanRight
        }
    }

    private fun sanitize(input: String): String {
        return input
            .replace("\u09F3", "Tk ")
            .replace("৳", "Tk ")
            .replace("–", "-")
            .replace("—", "-")
            .replace(Regex("[^\\x20-\\x7E]"), "")
            .trim()
    }
}
