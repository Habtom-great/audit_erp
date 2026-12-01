function sendMessage() {

    const input = document.getElementById("userMessage");
    const messages = document.getElementById("chatMessages");

    const message = input.value.trim();

    if (message === "") {
        return;
    }


    // User message

    const userDiv = document.createElement("div");

    userDiv.className = "message user-message";

    userDiv.innerHTML = `
        <div class="message-content">
            ${escapeHtml(message)}
        </div>
    `;

    messages.appendChild(userDiv);


    // Clear input

    input.value = "";


    // Temporary AI response

    setTimeout(function() {

        const botDiv = document.createElement("div");

        botDiv.className = "message bot-message";

        botDiv.innerHTML = `
            <div class="avatar">🤖</div>

            <div class="message-content">
                <strong>AI Audit Assistant</strong>

                <p>
                    I received your question:
                </p>

                <p>
                    "${escapeHtml(message)}"
                </p>

                <p>
                    AI database integration will be added in the next step.
                </p>
            </div>
        `;

        messages.appendChild(botDiv);

        messages.scrollTop = messages.scrollHeight;

    }, 500);


    messages.scrollTop = messages.scrollHeight;
}


/* Prevent HTML injection */

function escapeHtml(text) {

    const div = document.createElement("div");

    div.textContent = text;

    return div.innerHTML;
}


/* Enter = Send */

document.getElementById("userMessage").addEventListener("keydown", function(event) {

    if (event.key === "Enter" && !event.shiftKey) {

        event.preventDefault();

        sendMessage();
    }

});