package com.elitespaceinteriors.rabills

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.Json

// Amounts and quantities arrive as text the server has already calculated and formatted. The app never does arithmetic on them.
val json = Json { ignoreUnknownKeys = true; explicitNulls = true; encodeDefaults = true }

@Serializable data class Me(val id: Long, val name: String, val email: String? = null, val can: Rights = Rights())
@Serializable data class Rights(val view: Boolean = false, val create: Boolean = false)
@Serializable data class Page<T>(val data: List<T>, @SerialName("next_page") val nextPage: Int? = null, val total: Int = 0)

@Serializable data class BillRow(
    val id: Long, @SerialName("ra_number") val raNumber: String, val sequence: Int, @SerialName("is_final") val isFinal: Boolean = false,
    val status: String, val client: String, val project: String, @SerialName("po_number") val poNumber: String, val total: String,
)

@Serializable data class PurchaseOrder(
    val id: Long, @SerialName("po_number") val poNumber: String, val client: String, val project: String, val location: String = "",
    @SerialName("item_count") val itemCount: Int = 0,
)

@Serializable data class Bill(
    val id: Long, @SerialName("ra_number") val raNumber: String, val sequence: Int, @SerialName("is_final") val isFinal: Boolean = false,
    val status: String, val client: String, val project: String, @SerialName("po_number") val poNumber: String, val total: String,
    @SerialName("invoice_number") val invoiceNumber: String? = null, @SerialName("invoice_date") val invoiceDate: String? = null,
    @SerialName("lock_version") val lockVersion: Int, val subtotal: String, val tax: String, @SerialName("tax_label") val taxLabel: String,
    val claim: String, val cumulative: String, val excess: String, @SerialName("has_excess") val hasExcess: Boolean = false,
    val can: BillRights = BillRights(), val sheets: List<String> = emptyList(), val items: List<Item> = emptyList(), val history: List<Event> = emptyList(),
)

@Serializable data class BillRights(val edit: Boolean = false, val submit: Boolean = false, val download: Boolean = false)
@Serializable data class Event(val status: String, val by: String, val at: String, val remark: String = "")

@Serializable data class Item(
    val id: Long, val number: String, val section: String = "", val title: String, val description: String = "", val uom: String, val mode: String,
    @SerialName("is_extra") val isExtra: Boolean = false, @SerialName("po_quantity") val poQuantity: String, val rate: String,
    val measured: String, val limit: String, val previous: String, val claim: String, val amount: String, val pending: String,
    @SerialName("over_limit") val overLimit: Boolean = false, val correction: Boolean = false,
    val lines: List<Line> = emptyList(), val earlier: List<Earlier> = emptyList(),
)

@Serializable data class Earlier(val sequence: Int, val claim: String, val lines: List<Line>)

@Serializable data class Line(
    val uuid: String, val revision: Int? = null, val location: String = "", val count: String = "", val length: String = "",
    val width: String = "", val height: String = "", val basis: String = "auto", val quantity: String = "",
) {
    fun sameValues(other: Line) = location == other.location && count == other.count && length == other.length &&
        width == other.width && height == other.height && basis == other.basis
}

@Serializable data class Sheet(
    val name: String, val head: Int = 0, val widths: List<Double>, val merges: List<List<Int>> = emptyList(), val portrait: Boolean = false,
    val rows: List<List<List<String>>>,
)

/** One unsent change on this phone. There is at most one per line; editing again replaces it and raises [edit]. */
data class Pending(
    val line: Line, val billId: Long, val itemId: Long, val delete: Boolean, val baseRevision: Int?, val edit: Int = 1,
    val problem: String? = null, val theirs: Line? = null, val conflict: Boolean = false,
)

enum class SendState { Saved, Waiting, Attention }

data class ShownLine(val line: Line, val state: SendState, val pending: Pending? = null)

/** The server's lines with this phone's unsent changes laid over them. */
fun shownLines(item: Item, pending: List<Pending>): List<ShownLine> {
    val mine = pending.filter { it.itemId == item.id }.associateBy { it.line.uuid }
    fun state(p: Pending) = if (p.problem != null) SendState.Attention else SendState.Waiting
    val known = item.lines.mapNotNull { line ->
        val p = mine[line.uuid]
        when {
            p == null -> ShownLine(line, SendState.Saved)
            p.delete && p.problem == null -> null
            else -> ShownLine(if (p.delete) line else p.line, state(p), p)
        }
    }
    val ids = item.lines.map { it.uuid }.toSet()
    return known + mine.values.filter { it.line.uuid !in ids && (!it.delete || it.problem != null) }.map { ShownLine(it.line, state(it), it) }
}
