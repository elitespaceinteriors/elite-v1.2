package com.elitespaceinteriors.rabills

import android.content.ContentValues
import android.content.Context
import android.database.Cursor
import android.database.sqlite.SQLiteDatabase
import android.database.sqlite.SQLiteOpenHelper
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.update

/** Saved bills and unsent changes. Unsent rows carry their account, so a shared phone never sends one person's entries as another. */
class Database(context: Context, private val account: () -> Long) : SQLiteOpenHelper(context, "rabills.db", null, 1), Store {
    private val changes = MutableStateFlow(0)
    /** Rises after every write, so screens know to read again. */
    val version: StateFlow<Int> = changes

    override fun onCreate(db: SQLiteDatabase) {
        db.execSQL("CREATE TABLE saved (name TEXT PRIMARY KEY, json TEXT NOT NULL)")
        db.execSQL("""CREATE TABLE pending (uuid TEXT PRIMARY KEY, account INTEGER NOT NULL, bill_id INTEGER NOT NULL, item_id INTEGER NOT NULL,
            is_delete INTEGER NOT NULL, base_revision INTEGER, edit INTEGER NOT NULL, line TEXT NOT NULL, problem TEXT, theirs TEXT, conflict INTEGER NOT NULL, position INTEGER NOT NULL)""")
    }

    override fun onUpgrade(db: SQLiteDatabase, old: Int, new: Int) = Unit

    override fun pending(billId: Long?): List<Pending> = if (billId == null) query("account = ?", account())
        else query("account = ? AND bill_id = ?", account(), billId)

    override fun find(uuid: String) = query("account = ? AND uuid = ?", account(), uuid).firstOrNull()

    @Synchronized override fun put(change: Pending) {
        val db = writableDatabase
        val position = db.rawQuery("SELECT position FROM pending WHERE uuid = ? UNION ALL SELECT COALESCE(MAX(position), 0) + 1 FROM pending LIMIT 1", arrayOf(change.line.uuid))
            .use { it.moveToFirst(); it.getLong(0) }
        db.insertWithOnConflict("pending", null, ContentValues().apply {
            put("uuid", change.line.uuid); put("account", account()); put("bill_id", change.billId); put("item_id", change.itemId)
            put("is_delete", change.delete); put("base_revision", change.baseRevision); put("edit", change.edit)
            put("line", json.encodeToString(Line.serializer(), change.line)); put("problem", change.problem)
            put("theirs", change.theirs?.let { json.encodeToString(Line.serializer(), it) }); put("conflict", change.conflict); put("position", position)
        }, SQLiteDatabase.CONFLICT_REPLACE)
        changes.update { it + 1 }
    }

    @Synchronized override fun remove(uuid: String) {
        writableDatabase.delete("pending", "account = ? AND uuid = ?", arrayOf("${account()}", uuid))
        changes.update { it + 1 }
    }

    @Synchronized override fun replaceIfUnchanged(uuid: String, edit: Int, change: Pending?): Boolean {
        if (find(uuid)?.edit != edit) return false
        if (change == null) remove(uuid) else put(change)
        return true
    }

    override fun saveBill(bill: Bill) = save("bill:${bill.id}", json.encodeToString(Bill.serializer(), bill))
    override fun bill(id: Long): Bill? = saved("bill:$id")?.let { runCatching { json.decodeFromString(Bill.serializer(), it) }.getOrNull() }

    fun save(name: String, value: String) {
        writableDatabase.insertWithOnConflict("saved", null, ContentValues().apply { put("name", name); put("json", value) }, SQLiteDatabase.CONFLICT_REPLACE)
        changes.update { it + 1 }
    }

    fun saved(name: String): String? = readableDatabase.rawQuery("SELECT json FROM saved WHERE name = ?", arrayOf(name)).use { if (it.moveToFirst()) it.getString(0) else null }

    /** Signing out removes the bills from the phone. Unsent entries stay for the account that made them. */
    fun forgetBills() {
        writableDatabase.delete("saved", null, null)
        changes.update { it + 1 }
    }

    private fun query(where: String, vararg args: Any): List<Pending> = readableDatabase
        .rawQuery("SELECT bill_id, item_id, is_delete, base_revision, edit, line, problem, theirs, conflict FROM pending WHERE $where ORDER BY position", args.map { "$it" }.toTypedArray())
        .use { c -> buildList { while (c.moveToNext()) add(read(c)) } }

    private fun read(c: Cursor) = Pending(
        billId = c.getLong(0), itemId = c.getLong(1), delete = c.getInt(2) != 0, baseRevision = if (c.isNull(3)) null else c.getInt(3), edit = c.getInt(4),
        line = json.decodeFromString(Line.serializer(), c.getString(5)), problem = c.getString(6),
        theirs = c.getString(7)?.let { json.decodeFromString(Line.serializer(), it) }, conflict = c.getInt(8) != 0,
    )
}
