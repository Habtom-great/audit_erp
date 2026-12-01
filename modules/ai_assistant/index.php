<?php
include '../../config/database.php';
include '../../includes/header.php';
?>

<div class="ai-page">

    <div class="ai-header">
        <div>
            <h1>🤖 AI Audit Assistant</h1>
            <p>Your intelligent assistant for the Audit ERP</p>
        </div>
    </div>

    <div class="chat-container">

        <!-- Chat Messages -->
        <div class="chat-messages" id="chatMessages">

            <div class="message bot-message">
                <div class="avatar">🤖</div>

                <div class="message-content">
                    <strong>AI Audit Assistant</strong>

                    <p>
                        Hello! I am your Audit ERP Assistant.
                        You can ask me questions about audit engagements,
                        risks, findings, controls and reports.
                    </p>

                    <p>
                        For example:
                    </p>

                    <ul>
                        <li>Show me high-risk engagements.</li>
                        <li>Show unresolved audit findings.</li>
                        <li>Which engagements are overdue?</li>
                        <li>Explain inherent risk.</li>
                    </ul>
                </div>
            </div>

        </div>


        <!-- Chat Input -->
        <div class="chat-input-area">

            <textarea
                id="userMessage"
                placeholder="Ask your Audit Assistant..."
                rows="1"
            ></textarea>

            <button id="sendButton" onclick="sendMessage()">
                Send
            </button>

        </div>

    </div>

</div>

<link rel="stylesheet" href="chat.css">
<script src="chat.js"></script>

<?php include '../../includes/footer.php'; ?>