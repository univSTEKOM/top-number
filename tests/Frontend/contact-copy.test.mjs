import test from 'node:test';
import assert from 'node:assert/strict';
import { createCopyFlow, estimateClipboardTimestamp, writeClipboardWithGestureFallback } from '../../resources/js/contact-copy.js';

function harness({ clipboardFails = false, completeOffline = false, responseLost = false, outboxFailsAfterCopy = false, failureOffline = false, prepareError = null } = {}) {
    const calls = [];
    const saved = new Map();
    const server = {status:'prepared', uncertain:false, attempt:null, confirmations:0, copiedAt:null, releases:0};
    let attemptSequence=0;
    let offline=completeOffline;
    let lose=responseLost;
    const record={id:'batch',ids:[12,14],phase:'preparing'};
    const api=async(action,value)=>{
        calls.push([action,{...value}]);
        if(action==='prepare' && prepareError) throw prepareError;
        if(action==='start') {
            server.uncertain ||= !!value.previousUnknown || !!server.attempt;
            server.attempt=value.attemptId;
        }
        if(action==='failed') {
            if(failureOffline) throw new Error('Offline');
            if(!server.uncertain) {server.status='cancelled';server.releases++;}
        }
        if(action==='complete') {
            if(offline) {offline=false;throw new Error('Offline');}
            if(server.status!=='completed') {server.status='completed';server.confirmations++;server.copiedAt=value.copiedAt;}
            else assert.equal(value.copiedAt,server.copiedAt);
            if(lose) {lose=false;throw new Error('response lost after commit');}
        }
        return {status:server.status,text:'selected 12 and 14',contact_ids:value.ids,server_time:'2026-12-16T02:00:00Z',can_write:true,clipboard_uncertain:server.uncertain};
    };
    const save=(value,id)=>{
        calls.push(['save',value?.phase??'clear']);
        if(value?.phase==='copied' && outboxFailsAfterCopy) throw new Error('Quota');
        if(value) saved.set(value.id,{...value});else saved.delete(id);
    };
    const clipboard=async text=>{calls.push(['clipboard',text]);if(clipboardFails)throw new Error('Denied');};
    const newFlow=(write=clipboard)=>createCopyFlow({api,save,clipboard:write,makeAttemptId:()=>`attempt-${++attemptSequence}`,now:()=> '2026-12-16T09:00:00+07:00'});
    return {calls,saved,server,record,newFlow,flow:newFlow()};
}

test('copies only selected reserved payload after durable backend attempt then confirms', async()=>{
    const h=harness();await h.flow.run(h.record);
    assert.deepEqual(h.calls.filter(([a])=>a!=='save').map(([a])=>a),['prepare','start','clipboard','complete']);
    assert.equal(h.calls.find(([a])=>a==='clipboard')[1],'selected 12 and 14');
    assert.deepEqual(h.calls.find(([a])=>a==='prepare')[1].ids,[12,14]);
    assert.equal(h.server.confirmations,1);assert.equal(h.saved.size,0);
});

test('first definite clipboard failure reports failure and can release without target',async()=>{
    const h=harness({clipboardFails:true});await assert.rejects(h.flow.run(h.record),/Clipboard gagal/);
    assert.equal(h.server.confirmations,0);assert.equal(h.server.releases,1);
    assert.equal(h.calls.some(([a])=>a==='cancel'),false);assert.equal(h.saved.size,0);
});

test('OS success then browser death before complete: failed recovery never releases',async()=>{
    const h=harness({completeOffline:true});await assert.rejects(h.flow.run(h.record),/Copy berhasil/);
    // Simulate the crash window: last durable state predates the successful OS write.
    const old={...h.record,phase:'copying',attemptId:h.server.attempt};
    h.saved.set(old.id,old);
    const reopened=h.newFlow(async()=>{throw new Error('Permission denied on new tab');});
    await assert.rejects(reopened.recover(old),/tetap tertahan/);
    assert.equal(h.server.status,'prepared');assert.equal(h.server.releases,0);
    assert.equal(h.calls.some(([a])=>a==='cancel'),false);
    assert.equal(h.saved.get('batch').phase,'unknown');
});

test('outbox write fails after successful clipboard: backend still confirms without cancel',async()=>{
    const h=harness({outboxFailsAfterCopy:true});const result=await h.flow.run(h.record);
    assert.equal(result.status,'completed');assert.equal(h.server.confirmations,1);assert.equal(h.server.releases,0);
});

test('outbox and network fail after clipboard: same-tab recovery retains UUID and time in RAM',async()=>{
    const h=harness({outboxFailsAfterCopy:true,completeOffline:true});
    await assert.rejects(h.flow.run(h.record),/Copy berhasil/);
    const stale=h.saved.get('batch');assert.equal(stale.phase,'copying');
    await h.flow.recover(stale);
    const confirms=h.calls.filter(([a])=>a==='complete').map(([,r])=>r);
    assert.equal(confirms[0].attemptId,confirms[1].attemptId);assert.equal(confirms[0].copiedAt,confirms[1].copiedAt);
    assert.equal(h.calls.filter(([a])=>a==='clipboard').length,1);assert.equal(h.server.releases,0);
});

test('unknown first outcome and failed retry never calls cancel or releases',async()=>{
    const h=harness({clipboardFails:true});await assert.rejects(h.flow.recover({...h.record,phase:'unknown'}),/tetap tertahan/);
    assert.equal(h.server.releases,0);assert.equal(h.server.confirmations,0);assert.equal(h.server.uncertain,true);
});

test('complete committed but response lost: repeated complete never recopies or double counts',async()=>{
    const h=harness({responseLost:true});await assert.rejects(h.flow.run(h.record),/Copy berhasil/);
    const copied=h.saved.get('batch');for(let i=0;i<5;i++)await h.flow.recover(copied);
    assert.equal(h.server.confirmations,1);assert.equal(h.calls.filter(([a])=>a==='clipboard').length,1);
    assert.equal(new Set(h.calls.filter(([a])=>a==='complete').map(([,r])=>r.attemptId+'|'+r.copiedAt)).size,1);
});

test('reopened tab retries known success using saved UUID and timestamp, without clipboard',async()=>{
    const h=harness({completeOffline:true});await assert.rejects(h.flow.run(h.record),/Copy berhasil/);
    const copied=h.saved.get('batch');const reopened=h.newFlow(async()=>{throw new Error('Must not recopy');});
    await reopened.recover(copied);assert.equal(h.server.confirmations,1);assert.equal(h.server.releases,0);
});

test('failed first-attempt notification is retried as failure, never as another clipboard operation',async()=>{
    const h=harness({clipboardFails:true,failureOffline:true});await assert.rejects(h.flow.run(h.record),/tetap tertahan/);
    assert.equal(h.saved.get('batch').phase,'failed');
    await assert.rejects(h.flow.recover(h.saved.get('batch')),/Offline/);
    assert.equal(h.calls.filter(([a])=>a==='clipboard').length,1);assert.equal(h.server.releases,0);
});

test('legacy cancel state is treated as unknown instead of releasing an old reservation',async()=>{
    const h=harness({clipboardFails:true});await assert.rejects(h.flow.recover({...h.record,phase:'cancel'}),/tetap tertahan/);
    assert.equal(h.server.releases,0);assert.equal(h.calls.some(([a])=>a==='cancel'),false);
});

test('storage unavailable before prepare prevents backend and clipboard actions',async()=>{
    let touched=0;const flow=createCopyFlow({api:async()=>{touched++;},clipboard:async()=>{touched++;},save:()=>{throw new Error('Storage denied');}});
    await assert.rejects(flow.run({id:'one',ids:[1]}),/Storage denied/);assert.equal(touched,0);
});

test('another UUID cannot replace unresolved payload after copy/confirmation failure',async()=>{
    const h=harness({completeOffline:true});await assert.rejects(h.flow.run(h.record));
    await assert.rejects(h.flow.run({id:'other',ids:[9]}),/Selesaikan batch/);
    assert.equal(h.calls.filter(([a])=>a==='prepare').length,1);
});

test('definitive prepare rejection clears fresh local intent and never touches clipboard',async()=>{
    const h=harness({prepareError:Object.assign(new Error('Claimed'),{status:409})});
    await assert.rejects(h.flow.run(h.record),/Claimed/);assert.equal(h.saved.size,0);
    assert.equal(h.calls.some(([a])=>a==='clipboard'),false);
});

test('reopening after a failed prepare clears the local draft once the server confirms it is missing', async () => {
    const record = { id: 'draft', ids: [12], phase: 'preparing' };
    const saved = new Map([[record.id, record]]);
    const flow = createCopyFlow({
        api: async (action, input) => {
            assert.equal(action, 'state');
            assert.equal(input.id, record.id);
            throw Object.assign(new Error('Batch copy tidak ditemukan.'), { status: 404, code: 'copy_batch_missing' });
        },
        clipboard: async () => assert.fail('The check must not access the clipboard'),
        save: (value, id) => { assert.equal(value, null); saved.delete(id); },
    });

    await flow.reconcileState(record);
    assert.equal(saved.size, 0);
});

test('reopening retains pending records if the reservation exists or its absence cannot be verified', async () => {
    const record = { id: 'draft', ids: [12], phase: 'preparing' };
    const flow = createCopyFlow({
        api: async () => ({ status: 'prepared' }),
        save: () => assert.fail('The active reservation must remain pending'),
    });
    assert.equal((await flow.reconcileState(record)).status, 'prepared');

    const failedCheck = createCopyFlow({
        api: async () => { throw Object.assign(new Error('Unavailable'), { status: 500 }); },
        save: () => assert.fail('An unverified record must remain pending'),
    });
    await assert.rejects(failedCheck.reconcileState(record), /Unavailable/);
});

test('reopened unknown batch resolved administratively clears outbox without another clipboard attempt',async()=>{
    const h=harness();h.server.status='consumed';
    h.saved.set('batch',{...h.record,phase:'unknown'});
    const result=await h.flow.recover(h.saved.get('batch'));
    assert.equal(result.status,'consumed');assert.equal(h.saved.size,0);
    assert.equal(h.calls.some(([a])=>a==='clipboard'||a==='start'),false);
    assert.equal(h.server.confirmations,0);assert.equal(h.server.releases,0);
});

test('same UUID cannot be retried with changed IDs',async()=>{
    const h=harness({completeOffline:true});await assert.rejects(h.flow.run(h.record));
    await assert.rejects(h.flow.run({...h.record,ids:[99]}),/Payload batch/);
    assert.equal(h.calls.filter(([a])=>a==='prepare').length,1);
});

test('known-success outbox reconciles an admin-closed batch without inventing copy credit',async()=>{
    const calls=[];
    const record={id:'held',ids:[1],phase:'copied',attemptId:'attempt',copiedAt:'2026-12-16T02:00:00Z'};
    const flow=createCopyFlow({
        api:async action=>{calls.push(action);if(action==='complete')throw Object.assign(new Error('Closed'),{status:409});return {status:'consumed',contact_ids:[1]};},
        clipboard:async()=>{throw new Error('Must not copy');},save:()=>{},
    });
    assert.equal((await flow.recover(record)).status,'consumed');
    assert.deepEqual(calls,['complete','state']);
});

test('outbox deletion failure after server acknowledgement does not strand an in-memory batch',async()=>{
    let copied=0;
    const flow=createCopyFlow({
        api:async(action,record)=>({status:action==='complete'?'completed':'prepared',can_write:true,text:'reserved',contact_ids:record.ids,server_time:'2026-12-16T02:00:00Z'}),
        clipboard:async()=>{copied++;},now:()=> '2026-12-16T02:00:00Z',makeAttemptId:()=> 'attempt',
        save:record=>{if(!record)throw new Error('Storage denied');},
    });
    await flow.run({id:'first',ids:[1],phase:'preparing'});
    await flow.run({id:'second',ids:[2],phase:'preparing'});
    assert.equal(copied,2);
});

test('browser activation rejection can be recovered only through an explicit clipboard click', async () => {
    let writes = 0;
    let gestures = 0;
    await writeClipboardWithGestureFallback('selected only', async text => {
        assert.equal(text, 'selected only');
        if (++writes === 1) throw Object.assign(new Error('Activation expired'), { name: 'NotAllowedError' });
    }, async write => { gestures++; await write(); });
    assert.equal(writes, 2);
    assert.equal(gestures, 1);
});

test('clipboard permission denial after explicit click is still a failure', async () => {
    await assert.rejects(writeClipboardWithGestureFallback('one', async () => {
        throw Object.assign(new Error('Denied'), { name: 'NotAllowedError' });
    }, async write => write()), /Denied/);
});

test('server-calibrated monotonic time accounts for response travel across Jakarta midnight',()=>{
    const result=estimateClipboardTimestamp('2026-12-16T16:59:59.600Z',1000,3000,3200);
    assert.equal(result.copiedAt,'2026-12-16T17:00:00.800Z');
    assert.equal(result.timing.uncertainty_ms,1001);
});

test('database processing time is not mistaken for return-network delay',()=>{
    const result=estimateClipboardTimestamp('2026-12-16T16:59:59.600Z',1000,5000,5100,3800);
    assert.equal(result.copiedAt,'2026-12-16T16:59:59.800Z');
    assert.equal(result.timing.uncertainty_ms,101);
});

test('clipboard time follows monotonic elapsed time, including restored user activation, without device wall clock',()=>{
    const result=estimateClipboardTimestamp('2026-12-16T16:59:50.250Z',10,210,15210,100);
    assert.equal(result.copiedAt,'2026-12-16T17:00:05.300Z');
    assert.equal(result.timing.elapsed_after_response_ms,15000);
});
