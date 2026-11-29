# Disclose Capability Proposals from Code

**Status** Accepted

A developer may review a Capability Proposal without permission to read the underlying records. The submitted task and agent response can contain protected values, including values unfamiliar to the server.

Host apps register reviewer-safe gap descriptions in Code. The agent can select a gap key, and the server looks up the task summary, name, kind, and intended benefit before writing a row. The server checks that the capability is absent from the available catalog. A separate host Gate controls reading the queue. Only capability registration changes the available catalog.

The developer queue can capture gaps with approved descriptions. A host developer can register another description when the existing descriptions cannot express a gap safely.
