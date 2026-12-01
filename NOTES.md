# Technical task notes

First of all, thank you for taking the time to review this technical task. I'll do my best to detail the steps I've take to produce the piece of work. I'll be happy to answer any questions on the decisions I've made.

## Setup
- I currently work in containerised environments so have installed sail to get the project running.
- Given working AI-natively, I've installed laravel/boost and added some skills (generate-plan and implement-plan) to help produce the work.
- I've excluded these from the PR, but you can still see the changes commit history.

## AI workflow
- I have written high level specifications to describe the behaviour of each feature [see tasks](project/tasks).
- These tasks have been fed into copilot to generate technical requirement documents and have context of the codebase etc [see plans](project/plans).
- I have reviewed these documents to ensure the implementation aligns with my intent.

## Key decisions and trade-offs
- Each filter is stored in a column in a table. This is fine for a small list of filters with low data requirements, but will cause issues if we introduce more complex filter types and require a migration each time. Also, the criteria hash would need rehashing each time.
- Given we have no listing management system, I have decided to decouple the alert functionality from making a listing live. A simple event/listener has been used. This is not currently a queued job, but could easily be converted to one.
- To test a listing going live, I have created an artisan command `php artisan listing:live {id}`. This will transition the status and emit an event to process the alerts.

## Deliberately missing
- Making a listing live from the UI is not is scope. I have added a simple eloquent command for testing purposes.

## Future scope
- I would consider implementing a notification frequency
- Additional browser testing for critical pathways
- Using a UI library or Extracting UI components out e.g. confirmation modal, buttons and callouts.
- Marking alerts as viewed and implementing a retention period

## Potential pitfalls
- Deleting a listing or changing the status to draft will result in the alert links returning 404. For email functionality, this would be expected (we can't change the email once sent out). A more graceful solution might be to show a "no longer available" message for these listing.
- As the dataset grows the query will naturally take longer to process. This will be fine at smaller sizes but would potentially need adding to a queue for processing, especially if we are sending out emails. Depending on the production database, the query could be analysed and probably optimised further.


# Optional work

## Backfill
Users will have already selected the filters they want before they can save a search. I would suspect they will have already applied them and browsed the listings before making a decision the search was useful. I would also suspect users want to see fresh listings, rather than those that may have been live for a while.

For the time being, I would limit the scope of the alerts to future listings.

Other considerations:
- When viewing saved alerts, functionality could be provided to re-run the filter on all listings.
- If the alerts system developed into a shortlisting process, it may be useful to backfill at that point so users could action older listings.
- It's important to consider what happens to alerts when a listing is no longer live. If we backfill lots of older listings which are taken down shortly after, users may have a negative experience.

## Duplicate emails
Users have already complained to support that they receive a log of spam from other tools. I would be cautious about how many emails we send out.

My initial thought would be to send an email summarising the users saved searches, providing a limited number of listings. The mail should clearly show how many new listings have been added since the last alert was generated and have well defined CTAs to view the specific listings or all the alerts.

Other considerations:
- It would be wise to limit the number of listings in the email regardless of the number of saved searches.
- I would try to avoid sending the same listing out across multiple summary emails.
- Providing users with the ability to set their notification preferences would be particularly useful here. Against each search we could give options such as notify immediately, daily summary, weekly round up.

## Criteria

For a more complete solution, I would recommend refining the filters to give users more options on what they search for.
- Allowing for a price range to be specified allows users to narrow down the search to their affordability. Both ends of the range should be optional, with no overlap.
- I would imagine some users would also like to narrow down the number of beds available too.
- Depending on how widely spread the properties are, I would imagine a lot of users would like to find properties by providing an addresss/postcode and specifying a radius of their search. By acquiring the latitude and longitude, we could easily look up distances using a Haversine calculation.
